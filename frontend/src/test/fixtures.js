import { now } from '@/lib/dates';
export const specialty = {
  id: 2,
  name: 'Cardiología',
  description: 'Cuidado cardiovascular',
  is_active: true,
};
export const doctor = {
  id: 5,
  name: 'Dr. Luis Mena',
  license_number: 'MSP-12345',
  phone: '0990000000',
  bio: 'Especialista en salud cardiovascular.',
  is_active: true,
  specialties: [specialty],
};
export const patient = {
  id: 7,
  name: 'Ana Torres',
  email: 'ana@example.com',
  role: 'patient',
  is_active: true,
  patient: { id: 3, document_number: '0912345678', phone: '0991234567', birth_date: '1995-04-10' },
  doctor: null,
};
export const makeUser = (role = 'patient') => ({
  ...patient,
  role,
  ...(role === 'doctor'
    ? { doctor: { ...doctor, id: 5 }, patient: null }
    : role === 'admin'
      ? { patient: null }
      : {}),
});
export const bookingDate = () => now().add(1, 'day').format('YYYY-MM-DD');
export const slots = () =>
  [8, 9].map((hour) => ({
    starts_at: `${bookingDate()}T0${hour}:00:00-05:00`,
    ends_at: `${bookingDate()}T0${hour}:30:00-05:00`,
  }));
export const appointment = (overrides = {}) => ({
  id: 120,
  status: 'confirmed',
  starts_at: slots()[0].starts_at,
  ends_at: slots()[0].ends_at,
  reason: 'Control anual',
  doctor: { id: 5, name: doctor.name },
  specialty,
  patient: { id: 3, name: patient.name },
  cancellation_reason: null,
  reschedule_count: 0,
  can_cancel: true,
  can_reschedule: true,
  ...overrides,
});
export const paginated = (data, extra = {}) => ({
  data,
  meta: { current_page: 1, last_page: 1, total: data.length, per_page: 15, ...extra },
});
