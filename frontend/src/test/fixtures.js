import { now } from '@/lib/dates';

export const clinicaNorte = {
  id: 1,
  name: 'Clínica MediTurno Norte',
  slug: 'clinica-norte',
  status: 'active',
  timezone: 'America/Guayaquil',
  branding: { primary_color: '#696cff', logo_url: null },
  settings: {
    cancellation_min_hours: 2,
    booking_max_days_ahead: 60,
    allow_patient_overlap: false,
    slot_minutes: [15, 20, 30, 45, 60],
    branding: { primary_color: '#696cff', logo_url: null },
  },
};

export const clinicaSur = {
  id: 2,
  name: 'Clínica MediTurno Sur',
  slug: 'clinica-sur',
  status: 'active',
  timezone: 'America/Bogota',
  branding: { primary_color: '#0f766e', logo_url: null },
  settings: {
    cancellation_min_hours: 4,
    booking_max_days_ahead: 30,
    allow_patient_overlap: true,
    slot_minutes: [15, 30, 60],
    branding: { primary_color: '#0f766e', logo_url: null },
  },
};

export const clinicaSuspendida = {
  id: 3,
  name: 'Clínica Suspendida',
  slug: 'clinica-suspendida',
  status: 'suspended',
  timezone: 'America/Guayaquil',
  branding: { primary_color: '#8c57ff', logo_url: null },
  settings: {
    cancellation_min_hours: 2,
    booking_max_days_ahead: 60,
    allow_patient_overlap: false,
    branding: { primary_color: '#8c57ff', logo_url: null },
  },
};

const tenantSummary = (tenant) => ({
  id: tenant.id,
  name: tenant.name,
  slug: tenant.slug,
  timezone: tenant.timezone,
  branding: tenant.branding,
});

export const superAdmin = {
  id: 1,
  name: 'Super Admin',
  email: 'superadmin@mediturno.test',
  role: 'super_admin',
  is_active: true,
  tenant: null,
  patient: null,
  doctor: null,
};

export const centralMetrics = {
  totals: {
    tenants: 3,
    active_tenants: 2,
    suspended_tenants: 1,
    users: 42,
    doctors: 12,
    patients: 28,
    appointments: 135,
  },
};

export const specialty = {
  id: 2,
  name: 'Cardiología',
  description: 'Cuidado cardiovascular',
  is_active: true,
  tenant: { id: clinicaNorte.id, name: clinicaNorte.name, slug: clinicaNorte.slug },
};

export const surSpecialty = {
  id: 20,
  name: 'Pediatría',
  description: 'Atención integral infantil',
  is_active: true,
  tenant: { id: clinicaSur.id, name: clinicaSur.name, slug: clinicaSur.slug },
};

export const doctor = {
  id: 5,
  name: 'Dr. Luis Mena',
  license_number: 'MSP-12345',
  phone: '0990000000',
  bio: 'Especialista en salud cardiovascular.',
  is_active: true,
  tenant: { id: clinicaNorte.id, name: clinicaNorte.name, slug: clinicaNorte.slug },
  specialties: [specialty],
};

export const surDoctor = {
  id: 50,
  name: 'Dra. Sofía Paredes',
  license_number: 'MSP-67890',
  phone: '0981112233',
  bio: 'Especialista en pediatría clínica.',
  is_active: true,
  tenant: { id: clinicaSur.id, name: clinicaSur.name, slug: clinicaSur.slug },
  specialties: [surSpecialty],
};

export const patient = {
  id: 7,
  name: 'Ana Torres',
  email: 'ana@example.com',
  role: 'patient',
  is_active: true,
  tenant: null,
  patient: { id: 3, document_number: '0912345678', phone: '0991234567', birth_date: '1995-04-10' },
  doctor: null,
};

export const makeUser = (role = 'patient', clinic = clinicaNorte) => {
  if (role === 'super_admin') return { ...superAdmin };
  return {
    ...patient,
    role,
    tenant: role === 'doctor' || role === 'admin' ? tenantSummary(clinic) : null,
    ...(role === 'doctor'
      ? { doctor: { ...doctor, id: 5 }, patient: null }
      : role === 'admin'
        ? { patient: null }
        : {}),
  };
};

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
  tenant: { id: clinicaNorte.id, name: clinicaNorte.name, slug: clinicaNorte.slug },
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
