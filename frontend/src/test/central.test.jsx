import { describe, expect, it } from 'vitest';
import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { renderApp } from './render';
import { base, server } from './server';
import { clinicaNorte, clinicaSur, paginated, superAdmin } from './fixtures';
import { TOKEN_KEY } from '@/api/client';

describe('Central super_admin portal', () => {
  it('redirects /central/login to unified /login and opens platform metrics for super_admin', async () => {
    let loginTenantHeader = 'unset';
    let loginBody = null;

    server.use(
      http.post(`${base}/auth/login`, async ({ request }) => {
        loginTenantHeader = request.headers.get('x-tenant-slug');
        loginBody = await request.json();
        return HttpResponse.json({ token: 'central-jwt', user: superAdmin });
      }),
    );

    const user = userEvent.setup();
    renderApp('/central/login');

    await user.type(
      await screen.findByLabelText('Correo electrónico'),
      'superadmin@mediturno.test',
    );
    await user.type(screen.getByLabelText('Contraseña'), 'password');
    await user.click(screen.getByRole('button', { name: 'Iniciar sesión' }));

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Resumen global' }),
    ).toBeInTheDocument();
    expect(loginTenantHeader).toBeNull();
    expect(loginBody).toEqual({ email: 'superadmin@mediturno.test', password: 'password' });
    expect(localStorage.getItem(TOKEN_KEY)).toBe('central-jwt');
    expect(await screen.findByText('135')).toBeInTheDocument();
  });

  it('lists clinics, creates a new clinic with initial admin, and suspends an active clinic', async () => {
    const tenantsState = [{ ...clinicaNorte }, { ...clinicaSur }];

    server.use(
      http.get(`${base}/me`, () => HttpResponse.json({ data: superAdmin })),
      http.get(`${base}/central/tenants`, () => HttpResponse.json(paginated(tenantsState))),
      http.post(`${base}/central/tenants`, async ({ request }) => {
        const body = await request.json();
        const created = {
          id: 50,
          name: body.name,
          slug: body.slug,
          status: 'active',
          timezone: body.timezone,
          settings: body.settings,
        };
        tenantsState.unshift(created);
        return HttpResponse.json({ data: created }, { status: 201 });
      }),
      http.patch(`${base}/central/tenants/:id/suspend`, ({ params }) => {
        const id = Number(params.id);
        const index = tenantsState.findIndex((item) => item.id === id);
        if (index !== -1) {
          tenantsState[index] = { ...tenantsState[index], status: 'suspended' };
        }
        return HttpResponse.json({ data: tenantsState[index] });
      }),
    );

    const user = userEvent.setup();
    renderApp('/central/tenants', { authenticated: true });

    expect(await screen.findByText('Clínica MediTurno Norte')).toBeInTheDocument();
    expect(screen.getByText('Clínica MediTurno Sur')).toBeInTheDocument();

    // Create a new clinic via modal
    await user.click(screen.getByRole('button', { name: /Nueva clínica/i }));
    const dialog = await screen.findByRole('dialog');
    await user.type(within(dialog).getByLabelText('Nombre de la clínica'), 'Clínica Este');
    await user.type(within(dialog).getByLabelText('Identificador (slug)'), 'clinica-este');
    await user.type(within(dialog).getByLabelText('Nombre del administrador'), 'Carlos Pérez');
    await user.type(
      within(dialog).getByLabelText('Correo del administrador'),
      'admin@clinicaeste.test',
    );
    await user.type(within(dialog).getByLabelText('Contraseña inicial'), 'secret123');
    await user.click(within(dialog).getByRole('button', { name: 'Crear clínica' }));

    expect(await screen.findByText('Clínica Este')).toBeInTheDocument();

    // Suspend Clínica MediTurno Norte
    const norteRow = screen.getByText('Clínica MediTurno Norte').closest('tr');
    await user.click(within(norteRow).getByRole('button', { name: /Suspender/i }));
    const confirmDialog = await screen.findByRole('dialog');
    await user.click(within(confirmDialog).getByRole('button', { name: 'Confirmar suspensión' }));

    const updatedNorteRow = (await screen.findByText('Clínica MediTurno Norte')).closest('tr');
    expect(within(updatedNorteRow).getByText('Suspendida')).toBeInTheDocument();
  });

  it('redirects unauthenticated visitors on /central/tenants to /login', async () => {
    renderApp('/central/tenants');

    expect(
      await screen.findByRole('heading', { name: 'Qué gusto verte de nuevo' }),
    ).toBeInTheDocument();
  });
});
