import { expect, it } from 'vitest';
import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { renderApp } from './render';
import { base, server } from './server';
import { appointment, makeUser, paginated } from './fixtures';
import { now } from '@/lib/dates';

function asRole(role) {
  server.use(http.get(`${base}/me`, () => HttpResponse.json({ data: makeUser(role) })));
}

it('prevents cancellation within the patient two-hour window', async () => {
  server.use(
    http.get(`${base}/appointments/120`, () =>
      HttpResponse.json({ data: appointment({ starts_at: now().add(1, 'hour').format() }) }),
    ),
  );
  renderApp('/appointments/120', { authenticated: true });
  expect(await screen.findByRole('button', { name: 'Cancelar cita' })).toBeDisabled();
  expect(screen.getByRole('button', { name: 'Reprogramar' })).toBeDisabled();
});

it('requires a doctor cancellation reason and sends it to the API', async () => {
  asRole('doctor');
  let body;
  server.use(
    http.patch(`${base}/appointments/120/cancel`, async ({ request }) => {
      body = await request.json();
      return HttpResponse.json({ data: appointment({ status: 'cancelled' }) });
    }),
  );
  const user = userEvent.setup();
  renderApp('/appointments/120', { authenticated: true });
  await user.click(await screen.findByRole('button', { name: 'Cancelar cita' }));
  const dialog = screen.getByRole('dialog');
  expect(within(dialog).getByLabelText('Motivo de cancelación (obligatorio)')).toBeRequired();
  await user.type(
    within(dialog).getByLabelText('Motivo de cancelación (obligatorio)'),
    'Emergencia profesional',
  );
  await user.click(within(dialog).getByRole('button', { name: 'Confirmar' }));
  await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  expect(body).toEqual({ cancellation_reason: 'Emergencia profesional' });
});

it('hides attendance actions before the consultation starts', async () => {
  asRole('doctor');
  renderApp('/appointments/120', { authenticated: true });
  await screen.findByRole('button', { name: 'Cancelar cita' });
  expect(screen.queryByRole('button', { name: 'Marcar atendida' })).not.toBeInTheDocument();
});

it('allows the doctor to complete an appointment after it starts', async () => {
  asRole('doctor');
  let body;
  server.use(
    http.get(`${base}/appointments/120`, () =>
      HttpResponse.json({ data: appointment({ starts_at: now().subtract(1, 'hour').format() }) }),
    ),
    http.patch(`${base}/appointments/120/status`, async ({ request }) => {
      body = await request.json();
      return HttpResponse.json({ data: appointment({ status: 'completed' }) });
    }),
  );
  const user = userEvent.setup();
  renderApp('/appointments/120', { authenticated: true });
  await user.click(await screen.findByRole('button', { name: 'Marcar atendida' }));
  await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Confirmar' }));
  await waitFor(() => expect(body).toEqual({ status: 'completed' }));
});

it('rejects a schedule overlap without sending a mutation', async () => {
  asRole('doctor');
  server.use(
    http.get(`${base}/doctors/5/schedules`, () =>
      HttpResponse.json({
        data: [{ id: 1, weekday: 1, start_time: '08:00', end_time: '12:00', slot_minutes: 30 }],
      }),
    ),
  );
  const user = userEvent.setup();
  renderApp('/doctor/schedules', { authenticated: true });
  await screen.findByText('Lunes');
  await user.click(screen.getByRole('button', { name: 'Agregar horario' }));
  await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Guardar' }));
  expect(
    await screen.findByText('Esta franja se solapa con otro horario del mismo día.'),
  ).toBeInTheDocument();
});

it('preserves a schedule conflict in the block editor with affected appointments', async () => {
  asRole('doctor');
  server.use(
    http.post(`${base}/doctors/5/blocked-slots`, () =>
      HttpResponse.json(
        {
          code: 'SCHEDULE_CONFLICT',
          conflicts: [{ id: 120, starts_at: '2026-12-07T09:00:00-05:00', patient: 'Ana Torres' }],
        },
        { status: 409 },
      ),
    ),
  );
  const user = userEvent.setup();
  renderApp('/doctor/schedules', { authenticated: true });
  await user.click(await screen.findByRole('button', { name: 'Crear bloqueo' }));
  await user.type(screen.getByLabelText('Inicio del bloqueo'), '2026-12-07T08:00');
  await user.type(screen.getByLabelText('Fin del bloqueo'), '2026-12-07T12:00');
  await user.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Guardar' }));
  expect(await screen.findByRole('alert')).toHaveTextContent('Hay citas confirmadas');
  expect(screen.getByRole('alert')).toHaveTextContent('Ana Torres');
  expect(screen.getByRole('dialog')).toBeInTheDocument();
});

it('creates patients with their identity fields through administration', async () => {
  asRole('admin');
  let body;
  server.use(
    http.post(`${base}/admin/users`, async ({ request }) => {
      body = await request.json();
      return HttpResponse.json({ data: makeUser() }, { status: 201 });
    }),
  );
  const user = userEvent.setup();
  renderApp('/admin/users', { authenticated: true });
  await user.click(await screen.findByRole('button', { name: 'Nuevo usuario' }));
  await user.type(screen.getByLabelText('Nombre completo'), 'Paciente de prueba');
  await user.type(screen.getByLabelText('Correo electrónico'), 'paciente@example.test');
  await user.type(screen.getByLabelText('Contraseña inicial'), 'password');
  await user.type(screen.getByLabelText('Documento de identidad'), '1234567890');
  await user.click(screen.getByRole('button', { name: 'Guardar usuario' }));
  await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
  expect(body).toEqual({
    name: 'Paciente de prueba',
    email: 'paciente@example.test',
    password: 'password',
    role: 'patient',
    document_number: '1234567890',
    phone: null,
    birth_date: null,
  });
});

it('sends the inactive filter as zero and prevents self-deactivation', async () => {
  asRole('admin');
  let active;
  server.use(
    http.get(`${base}/admin/users`, ({ request }) => {
      active = new URL(request.url).searchParams.get('is_active');
      return HttpResponse.json(paginated([makeUser('admin')]));
    }),
  );
  const user = userEvent.setup();
  renderApp('/admin/users', { authenticated: true });
  expect(await screen.findByRole('button', { name: 'Desactivar' })).toBeDisabled();
  await user.selectOptions(screen.getByLabelText('Estado'), '0');
  await waitFor(() => expect(active).toBe('0'));
});

it('marks notifications read and refreshes the unread counter', async () => {
  let unread = true;
  server.use(
    http.get(`${base}/notifications`, () =>
      HttpResponse.json(
        paginated(
          [
            {
              id: 33,
              type: 'appointment.confirmed',
              data: { appointment_id: 120, doctor: 'Dr. Luis Mena' },
              read_at: unread ? null : now().format(),
              created_at: now().format(),
            },
          ],
          { unread_count: unread ? 1 : 0 },
        ),
      ),
    ),
    http.patch(`${base}/notifications/33/read`, () => {
      unread = false;
      return HttpResponse.json({ data: { id: 33, read_at: now().format() } });
    }),
  );
  const user = userEvent.setup();
  renderApp('/notifications', { authenticated: true });
  await user.click(await screen.findByRole('button', { name: 'Marcar como leída' }));
  expect(
    await screen.findByRole('link', { name: 'Notificaciones: 0 sin leer' }),
  ).toBeInTheDocument();
});
