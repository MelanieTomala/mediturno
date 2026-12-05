import { http, HttpResponse } from 'msw';
import { setupServer } from 'msw/node';
import {
  appointment,
  centralMetrics,
  clinicaNorte,
  clinicaSur,
  clinicaSuspendida,
  doctor,
  makeUser,
  paginated,
  slots,
  specialty,
  superAdmin,
  surSpecialty,
} from './fixtures';

export const base = 'http://localhost:8080/api/v1';

const defaultTenants = {
  'clinica-norte': clinicaNorte,
  'clinica-sur': clinicaSur,
  'clinica-suspendida': clinicaSuspendida,
};

function resolveTenant(request) {
  const slug = request.headers.get('x-tenant-slug');
  if (!slug) {
    return {
      error: HttpResponse.json(
        { code: 'TENANT_REQUIRED', message: 'Tenant required.' },
        { status: 400 },
      ),
    };
  }
  const tenant = defaultTenants[slug];
  if (!tenant) {
    return {
      error: HttpResponse.json(
        { code: 'TENANT_NOT_FOUND', message: 'Tenant not found.' },
        { status: 404 },
      ),
    };
  }
  if (tenant.status === 'suspended') {
    return {
      error: HttpResponse.json(
        { code: 'TENANT_SUSPENDED', message: 'Tenant suspended.' },
        { status: 403 },
      ),
    };
  }
  return { tenant };
}

function withTenant(handler) {
  return (info) => {
    const resolved = resolveTenant(info.request);
    if (resolved.error) return resolved.error;
    return handler({ ...info, tenant: resolved.tenant });
  };
}

export const server = setupServer(
  http.get(
    `${base}/tenant`,
    withTenant(({ tenant }) =>
      HttpResponse.json({
        data: {
          id: tenant.id,
          name: tenant.name,
          slug: tenant.slug,
          timezone: tenant.timezone,
          branding: tenant.branding,
        },
      }),
    ),
  ),
  http.get(
    `${base}/me`,
    withTenant(() => HttpResponse.json({ data: makeUser() })),
  ),
  http.get(
    `${base}/specialties`,
    withTenant(({ tenant }) =>
      HttpResponse.json({
        data: tenant.slug === 'clinica-sur' ? [surSpecialty] : [specialty],
      }),
    ),
  ),
  http.get(
    `${base}/doctors`,
    withTenant(() => HttpResponse.json(paginated([doctor]))),
  ),
  http.get(
    `${base}/doctors/5`,
    withTenant(() => HttpResponse.json({ data: doctor })),
  ),
  http.get(
    `${base}/doctors/5/availability`,
    withTenant(() => HttpResponse.json({ slots: slots() })),
  ),
  http.get(
    `${base}/doctors/5/schedules`,
    withTenant(() => HttpResponse.json({ data: [] })),
  ),
  http.get(
    `${base}/doctors/5/blocked-slots`,
    withTenant(() => HttpResponse.json({ data: [] })),
  ),
  http.get(
    `${base}/notifications`,
    withTenant(() => HttpResponse.json(paginated([], { unread_count: 0 }))),
  ),
  http.get(
    `${base}/appointments`,
    withTenant(() => HttpResponse.json(paginated([]))),
  ),
  http.get(
    `${base}/appointments/120`,
    withTenant(() => HttpResponse.json({ data: appointment() })),
  ),
  http.get(
    `${base}/admin/users`,
    withTenant(() => HttpResponse.json(paginated([makeUser()]))),
  ),
  http.get(
    `${base}/admin/dashboard`,
    withTenant(() =>
      HttpResponse.json({
        totals: {
          patients: 50,
          active_doctors: 20,
          active_specialties: 10,
          appointments_today: 14,
        },
        appointments_by_status: { confirmed: 80, completed: 95, cancelled: 12, no_show: 6 },
      }),
    ),
  ),
  http.post(
    `${base}/auth/logout`,
    withTenant(() => new HttpResponse(null, { status: 204 })),
  ),

  // Central Super Admin endpoints
  http.post(`${base}/central/auth/login`, () =>
    HttpResponse.json({ token: 'central-token', user: superAdmin }),
  ),
  http.post(`${base}/central/auth/logout`, () => new HttpResponse(null, { status: 204 })),
  http.get(`${base}/central/metrics`, () => HttpResponse.json(centralMetrics)),
  http.get(`${base}/central/tenants`, () =>
    HttpResponse.json(paginated([clinicaNorte, clinicaSur, clinicaSuspendida])),
  ),
  http.post(`${base}/central/tenants`, async ({ request }) => {
    const body = await request.json();
    return HttpResponse.json(
      {
        data: {
          id: 99,
          name: body.name,
          slug: body.slug,
          status: 'active',
          timezone: body.timezone || 'America/Guayaquil',
          settings: body.settings || {},
        },
      },
      { status: 201 },
    );
  }),
  http.put(`${base}/central/tenants/:id`, async ({ params, request }) => {
    const body = await request.json();
    return HttpResponse.json({
      data: {
        id: Number(params.id),
        name: body.name,
        slug: 'clinica-norte',
        status: 'active',
        timezone: body.timezone || 'America/Guayaquil',
        settings: body.settings || {},
      },
    });
  }),
  http.patch(`${base}/central/tenants/:id/suspend`, ({ params }) =>
    HttpResponse.json({
      data: { ...clinicaNorte, id: Number(params.id), status: 'suspended' },
    }),
  ),
  http.patch(`${base}/central/tenants/:id/activate`, ({ params }) =>
    HttpResponse.json({
      data: { ...clinicaSuspendida, id: Number(params.id), status: 'active' },
    }),
  ),
);
