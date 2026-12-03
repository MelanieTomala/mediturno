import { expect, it } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { renderApp } from './render';
import { base, server } from './server';
import { appointment, bookingDate, slots } from './fixtures';

async function chooseSlot(user) {
  await user.click(await screen.findByRole('button', { name: 'Elegir horario' }));
  await user.clear(screen.getByLabelText('Fecha de la consulta'));
  await user.type(screen.getByLabelText('Fecha de la consulta'), bookingDate());
  await user.click(await screen.findByRole('button', { name: '08:00 08:30' }));
  await user.click(screen.getByRole('button', { name: 'Continuar' }));
}
it('books a real selected slot and renders the server confirmation', async () => {
  let body;
  let authorization;
  server.use(
    http.post(`${base}/appointments`, async ({ request }) => {
      body = await request.json();
      authorization = request.headers.get('Authorization');
      return HttpResponse.json({ data: appointment() }, { status: 201 });
    }),
  );
  const user = userEvent.setup();
  renderApp('/patient/book?doctor_id=5&specialty_id=2', { authenticated: true });
  await chooseSlot(user);
  await user.type(screen.getByLabelText('Motivo de la consulta (opcional)'), 'Control anual');
  await user.click(screen.getByRole('button', { name: 'Confirmar reserva' }));
  expect(
    await screen.findByRole('heading', { name: 'Tu cita está confirmada' }),
  ).toBeInTheDocument();
  expect(body).toEqual({
    doctor_id: 5,
    specialty_id: 2,
    starts_at: slots()[0].starts_at,
    reason: 'Control anual',
  });
  expect(authorization).toBe('Bearer test-token');
});
it.each(['SLOT_TAKEN', 'PATIENT_OVERLAP'])(
  'handles %s and forces selection from refreshed availability',
  async (code) => {
    let taken = false;
    let count = 0;
    server.use(
      http.get(`${base}/doctors/5/availability`, () => {
        count++;
        return HttpResponse.json({ slots: taken ? [slots()[1]] : slots() });
      }),
      http.post(`${base}/appointments`, () => {
        taken = true;
        return HttpResponse.json({ code, message: 'Conflicto' }, { status: 409 });
      }),
    );
    const user = userEvent.setup();
    renderApp('/patient/book?doctor_id=5&specialty_id=2', { authenticated: true });
    await chooseSlot(user);
    await user.click(screen.getByRole('button', { name: 'Confirmar reserva' }));
    expect(await screen.findByRole('alert')).toHaveTextContent(
      code === 'SLOT_TAKEN' ? 'Otra persona reservó' : 'Ya tienes una cita',
    );
    expect(await screen.findByRole('button', { name: '09:00 09:30' })).toBeInTheDocument();
    await waitFor(() =>
      expect(screen.queryByRole('button', { name: '08:00 08:30' })).not.toBeInTheDocument(),
    );
    expect(screen.getByRole('button', { name: 'Continuar' })).toBeDisabled();
    expect(count).toBeGreaterThan(1);
  },
);
