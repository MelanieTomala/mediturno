import { http, HttpResponse } from 'msw';
import { setupServer } from 'msw/node';
import { appointment, doctor, makeUser, paginated, slots, specialty } from './fixtures';
export const base = 'http://localhost:8080/api/v1';
export const server = setupServer(
  http.get(`${base}/me`, () => HttpResponse.json({ data: makeUser() })),
  http.get(`${base}/specialties`, () => HttpResponse.json({ data: [specialty] })),
  http.get(`${base}/doctors`, () => HttpResponse.json(paginated([doctor]))),
  http.get(`${base}/doctors/5`, () => HttpResponse.json({ data: doctor })),
  http.get(`${base}/doctors/5/availability`, () => HttpResponse.json({ slots: slots() })),
  http.get(`${base}/doctors/5/schedules`, () => HttpResponse.json({ data: [] })),
  http.get(`${base}/doctors/5/blocked-slots`, () => HttpResponse.json({ data: [] })),
  http.get(`${base}/notifications`, () => HttpResponse.json(paginated([], { unread_count: 0 }))),
  http.get(`${base}/appointments`, () => HttpResponse.json(paginated([]))),
  http.get(`${base}/appointments/120`, () => HttpResponse.json({ data: appointment() })),
  http.get(`${base}/admin/users`, () => HttpResponse.json(paginated([makeUser()]))),
  http.get(`${base}/admin/dashboard`, () =>
    HttpResponse.json({
      totals: { patients: 50, active_doctors: 20, active_specialties: 10, appointments_today: 14 },
      appointments_by_status: { confirmed: 80, completed: 95, cancelled: 12, no_show: 6 },
    }),
  ),
  http.post(`${base}/auth/logout`, () => new HttpResponse(null, { status: 204 })),
);
