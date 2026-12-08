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
  surDoctor,
  surSpecialty,
} from './fixtures';

export const base = 'http://localhost:8080/api/v1';

const activeTenants = [clinicaNorte, clinicaSur];
const allSpecialties = [specialty, surSpecialty];
const allDoctors = [doctor, surDoctor];

export const server = setupServer(
  http.get(`${base}/tenants`, () =>
    HttpResponse.json({
      data: activeTenants.map(({ id, name, slug, timezone, branding }) => ({
        id,
        name,
        slug,
        timezone,
        branding,
      })),
    }),
  ),
  http.get(`${base}/me`, () => HttpResponse.json({ data: makeUser() })),
  http.get(`${base}/specialties`, ({ request }) => {
    const tenantId = new URL(request.url).searchParams.get('tenant_id');
    const items = tenantId
      ? allSpecialties.filter((item) => String(item.tenant?.id) === tenantId)
      : allSpecialties;
    return HttpResponse.json({ data: items });
  }),
  http.get(`${base}/doctors`, ({ request }) => {
    const params = new URL(request.url).searchParams;
    const tenantId = params.get('tenant_id');
    const specialtyId = params.get('specialty_id');
    let items = allDoctors;
    if (tenantId) {
      items = items.filter((item) => String(item.tenant?.id) === tenantId);
    }
    if (specialtyId) {
      items = items.filter((item) =>
        item.specialties?.some((spec) => String(spec.id) === specialtyId),
      );
    }
    return HttpResponse.json(paginated(items));
  }),
  http.get(`${base}/doctors/5`, () => HttpResponse.json({ data: doctor })),
  http.get(`${base}/doctors/50`, () => HttpResponse.json({ data: surDoctor })),
  http.get(`${base}/doctors/5/availability`, () => HttpResponse.json({ slots: slots() })),
  http.get(`${base}/doctors/5/schedules`, () => HttpResponse.json({ data: [] })),
  http.get(`${base}/doctors/5/blocked-slots`, () => HttpResponse.json({ data: [] })),
  http.get(`${base}/notifications`, () => HttpResponse.json(paginated([], { unread_count: 0 }))),
  http.get(`${base}/appointments`, () => HttpResponse.json(paginated([]))),
  http.get(`${base}/appointments/120`, () => HttpResponse.json({ data: appointment() })),
  http.get(`${base}/admin/users`, () => HttpResponse.json(paginated([makeUser()]))),
  http.get(`${base}/admin/dashboard`, () =>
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
  http.post(`${base}/auth/logout`, () => new HttpResponse(null, { status: 204 })),

  // Central Super Admin endpoints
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
