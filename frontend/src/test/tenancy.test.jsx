import { describe, expect, it } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { renderApp } from './render';
import { base, server } from './server';
import { appointment, clinicaSur, makeUser, paginated, surDoctor, surSpecialty } from './fixtures';
import { getSystemTimezone } from '@/lib/dates';

describe('Unified marketplace multi-tenant experience', () => {
  it('shows specialties and doctors from all clinics with badges and optional clinic filter', async () => {
    const user = userEvent.setup();
    renderApp('/doctors');

    expect(await screen.findByText('Dr. Luis Mena')).toBeInTheDocument();
    expect(screen.getByText('Dra. Sofía Paredes')).toBeInTheDocument();
    expect(screen.getAllByText('Clínica MediTurno Norte').length).toBeGreaterThan(0);
    expect(screen.getAllByText('Clínica MediTurno Sur').length).toBeGreaterThan(0);
    expect(screen.queryByLabelText('Cambiar clínica')).not.toBeInTheDocument();

    const clinicFilter = await screen.findByLabelText('Clínica');
    await user.selectOptions(clinicFilter, String(clinicaSur.id));

    await waitFor(() => {
      expect(screen.queryByText('Dr. Luis Mena')).not.toBeInTheDocument();
    });
    expect(screen.getByText('Dra. Sofía Paredes')).toBeInTheDocument();
  });

  it('applies automatic clinic branding and timezone when clinic staff logs in', async () => {
    server.use(
      http.post(`${base}/auth/login`, () =>
        HttpResponse.json({
          token: 'sur-admin-token',
          user: makeUser('admin', clinicaSur),
        }),
      ),
    );
    const user = userEvent.setup();
    renderApp('/login');

    await user.type(await screen.findByLabelText('Correo electrónico'), 'admin.sur@mediturno.test');
    await user.type(screen.getByLabelText('Contraseña'), 'password');
    await user.click(screen.getByRole('button', { name: 'Iniciar sesión' }));

    expect(
      await screen.findByRole('heading', { level: 1, name: 'Vista general' }),
    ).toBeInTheDocument();
    expect(screen.getAllByText('Clínica MediTurno Sur').length).toBeGreaterThan(0);
    await waitFor(() => {
      expect(document.documentElement.style.getPropertyValue('--primary')).toBe('#0f766e');
    });
    expect(getSystemTimezone()).toBe('America/Bogota');
  });

  it('displays clinic names in consolidated patient appointment history and detail', async () => {
    const surAppointment = appointment({
      id: 220,
      tenant: { id: clinicaSur.id, name: clinicaSur.name, slug: clinicaSur.slug },
      doctor: { id: surDoctor.id, name: surDoctor.name },
      specialty: surSpecialty,
    });
    server.use(
      http.get(`${base}/appointments`, () =>
        HttpResponse.json(paginated([appointment(), surAppointment])),
      ),
    );

    renderApp('/patient/appointments', { authenticated: true });

    expect(await screen.findByText('Dr. Luis Mena')).toBeInTheDocument();
    expect(screen.getByText('Dra. Sofía Paredes')).toBeInTheDocument();
    expect(screen.getByText('Clínica MediTurno Norte')).toBeInTheDocument();
    expect(screen.getByText('Clínica MediTurno Sur')).toBeInTheDocument();
  });
});
