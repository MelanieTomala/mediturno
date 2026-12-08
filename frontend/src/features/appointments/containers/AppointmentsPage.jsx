import { useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { CalendarDays, Plus } from 'lucide-react';
import { appointmentsApi } from '@/api/appointments';
import { useAuth } from '@/features/auth/AuthProvider';
import {
  Avatar,
  Badge,
  Card,
  Input,
  PageHeading,
  Pagination,
  QueryState,
  Select,
  Table,
  statusLabels,
} from '@/components/ui';
import { date, dayjs, now, today } from '@/lib/dates';
import { useAppointments } from '../hooks/useAppointments';
import AppointmentActions from '../components/AppointmentActions';
import DoctorSelect from '@/features/doctors/DoctorSelect';

export function AppointmentTable({ rows, showPatient = false }) {
  const columns = [
    {
      key: 'doctor',
      label: showPatient ? 'Paciente / profesional' : 'Profesional',
      render: (item) => (
        <div className="person-cell">
          <Avatar name={showPatient ? item.patient.name : item.doctor.name} />
          <span>
            <strong>{showPatient ? item.patient.name : item.doctor.name}</strong>
            <small>{showPatient ? item.doctor.name : item.specialty.name}</small>
          </span>
        </div>
      ),
    },
    ...(!showPatient
      ? [
          {
            key: 'tenant',
            label: 'Clínica',
            render: (item) => item.tenant?.name || '—',
          },
        ]
      : []),
    {
      key: 'starts_at',
      label: 'Fecha y hora',
      render: (item) => (
        <span>
          {date(item.starts_at, 'D MMM YYYY')}
          <small className="block">
            {date(item.starts_at, 'HH:mm')} – {date(item.ends_at, 'HH:mm')}
          </small>
        </span>
      ),
    },
    { key: 'status', label: 'Estado', render: (item) => <Badge status={item.status} /> },
    {
      key: 'action',
      label: 'Detalle',
      render: (item) => (
        <Link className="text-link" to={`/appointments/${item.id}`}>
          Ver cita →
        </Link>
      ),
    },
  ];
  return <Table columns={columns} rows={rows} />;
}
export default function AppointmentsPage({ agenda = false, admin = false }) {
  const [scope, setScope] = useState('upcoming');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const [from, setFrom] = useState(agenda ? today() : '');
  const [to, setTo] = useState('');
  const [weekly, setWeekly] = useState(false);
  const [doctorId, setDoctorId] = useState('');
  const filters = {
    page,
    status: status || undefined,
    scope: !agenda && !admin ? scope : undefined,
    from: from || undefined,
    to: agenda ? (weekly ? dayjs(from).add(6, 'day').format('YYYY-MM-DD') : from) : to || undefined,
    doctor_id: admin && doctorId ? doctorId : undefined,
  };
  const query = useAppointments(filters);
  const title = agenda ? 'Mi agenda' : admin ? 'Todas las citas' : 'Mis citas';
  const reset = (setter) => (event) => {
    setter(event.target.value);
    setPage(1);
  };
  return (
    <>
      <PageHeading
        eyebrow={
          agenda ? 'ESPACIO MÉDICO' : admin ? 'GESTIÓN DE CONSULTAS' : 'TU SALUD, ORGANIZADA'
        }
        title={title}
        description={
          agenda
            ? 'Consulta tus pacientes y gestiona la atención de cada día.'
            : 'Consulta los detalles y administra tus próximas consultas.'
        }
        action={
          !agenda &&
          !admin && (
            <Link to="/patient/book" className="button primary">
              <Plus size={18} />
              Reservar cita
            </Link>
          )
        }
      />
      {!agenda && !admin && (
        <div className="tabs">
          {[
            ['upcoming', 'Próximas citas'],
            ['past', 'Historial'],
          ].map(([value, label]) => (
            <button
              key={value}
              className={scope === value ? 'selected' : ''}
              onClick={() => {
                setScope(value);
                setPage(1);
              }}
            >
              {label}
            </button>
          ))}
        </div>
      )}
      <Card className="filter-bar">
        <Select label="Estado" value={status} onChange={reset(setStatus)}>
          <option value="">Todos los estados</option>
          {Object.entries(statusLabels).map(([value, label]) => (
            <option value={value} key={value}>
              {label}
            </option>
          ))}
        </Select>
        {(agenda || admin) && (
          <>
            <Input
              label={agenda ? 'Fecha' : 'Desde'}
              type="date"
              value={from}
              onChange={reset(setFrom)}
            />
            {admin && (
              <Input
                label="Hasta"
                type="date"
                min={from || undefined}
                value={to}
                onChange={reset(setTo)}
              />
            )}
            {agenda && (
              <Select
                label="Vista"
                value={weekly ? 'week' : 'day'}
                onChange={(event) => {
                  setWeekly(event.target.value === 'week');
                  setPage(1);
                }}
              >
                <option value="day">Día</option>
                <option value="week">7 días</option>
              </Select>
            )}
            {admin && (
              <div className="full">
                <DoctorSelect
                  value={doctorId}
                  onChange={(value) => {
                    setDoctorId(value);
                    setPage(1);
                  }}
                />
              </div>
            )}
          </>
        )}
      </Card>
      <QueryState
        query={query}
        empty={query.data?.data?.length === 0}
        emptyTitle="No hay citas en esta vista"
        emptyDescription="Las consultas que coincidan con tus filtros aparecerán aquí."
      >
        <Card className="table-card">
          <AppointmentTable rows={query.data?.data || []} showPatient={agenda || admin} />
          <Pagination meta={query.data?.meta} onChange={setPage} />
        </Card>
      </QueryState>
    </>
  );
}
export function AppointmentDetailPage() {
  const { id } = useParams();
  const { user } = useAuth();
  const query = useQuery({
    queryKey: ['appointments', id],
    queryFn: () => appointmentsApi.detail(id),
  });
  const item = query.data;
  return (
    <>
      <PageHeading
        eyebrow="DETALLE DE LA CONSULTA"
        title={`Cita #${id}`}
        action={
          <Link
            className="button secondary"
            to={
              user.role === 'patient'
                ? '/patient/appointments'
                : user.role === 'doctor'
                  ? '/doctor'
                  : '/admin/appointments'
            }
          >
            Volver a citas
          </Link>
        }
      />
      <QueryState query={query}>
        {item && (
          <div className="detail-grid">
            <Card className="appointment-summary">
              <span className="icon-tile">
                <CalendarDays size={28} />
              </span>
              <Badge status={item.status} />
              <h2>{date(item.starts_at, 'dddd, D [de] MMMM')}</h2>
              <p className="appointment-time">
                {date(item.starts_at, 'HH:mm')} – {date(item.ends_at, 'HH:mm')}
              </p>
              <small>Hora de Ecuador continental (UTC−5)</small>
              <hr />
              <dl className="summary-list">
                {item.tenant?.name && (
                  <div>
                    <dt>Clínica</dt>
                    <dd>{item.tenant.name}</dd>
                  </div>
                )}
                <div>
                  <dt>Profesional</dt>
                  <dd>{item.doctor.name}</dd>
                </div>
                <div>
                  <dt>Especialidad</dt>
                  <dd>{item.specialty.name}</dd>
                </div>
                <div>
                  <dt>Paciente</dt>
                  <dd>{item.patient.name}</dd>
                </div>
              </dl>
            </Card>
            <Card>
              <h2>Información de la cita</h2>
              <h3>Motivo de consulta</h3>
              <p className="preserve-lines">{item.reason || 'No se especificó un motivo.'}</p>
              {item.cancellation_reason && (
                <>
                  <h3>Motivo de cancelación</h3>
                  <p>{item.cancellation_reason}</p>
                </>
              )}
              {item.reschedule_count > 0 && (
                <p className="alert info">
                  Reprogramaciones: {item.reschedule_count}. Fecha anterior:{' '}
                  {date(item.previous_starts_at)}.
                </p>
              )}
              <hr />
              <h3>Gestionar esta consulta</h3>
              <AppointmentActions appointment={item} />
              <p className="muted small">
                El sistema valida la disponibilidad y los permisos al confirmar cada cambio.
              </p>
            </Card>
          </div>
        )}
      </QueryState>
    </>
  );
}
export function PatientDashboard() {
  const { user } = useAuth();
  const query = useAppointments({ scope: 'upcoming', status: 'confirmed', per_page: 5 });
  return (
    <>
      <PageHeading
        eyebrow="MI ESPACIO DE SALUD"
        title={`Hola, ${user.name.split(' ')[0]}`}
        description={date(now(), 'dddd, D [de] MMMM [de] YYYY')}
      />
      <section className="welcome-banner">
        <div>
          <span className="eyebrow">UN BUEN DÍA PARA CUIDARTE</span>
          <h2>
            Tu bienestar merece
            <br />
            un lugar en tu agenda.
          </h2>
          <p>Encuentra a tu especialista y reserva tu próximo momento de cuidado.</p>
          <Link to="/patient/book" className="button white">
            <Plus size={18} />
            Reservar una cita
          </Link>
        </div>
        <CalendarDays size={140} strokeWidth={1} aria-hidden="true" />
      </section>
      <div className="quick-links">
        <Link to="/doctors">
          <span className="icon-tile">
            <CalendarDays />
          </span>
          <div>
            <strong>Encuentra un médico</strong>
            <small>Conoce a nuestros profesionales</small>
          </div>
          <span>→</span>
        </Link>
        <Link to="/patient/appointments">
          <span className="icon-tile green">
            <CalendarDays />
          </span>
          <div>
            <strong>Mis consultas</strong>
            <small>Próximas citas e historial</small>
          </div>
          <span>→</span>
        </Link>
      </div>
      <div className="section-heading">
        <h2>Tus próximas consultas</h2>
        <Link to="/patient/appointments" className="text-link">
          Ver todas →
        </Link>
      </div>
      <QueryState
        query={query}
        empty={query.data?.data?.length === 0}
        emptyTitle="Tu agenda está libre"
        emptyDescription="Cuando reserves una cita, podrás consultar sus detalles aquí."
      >
        <Card className="table-card">
          <AppointmentTable rows={query.data?.data || []} />
        </Card>
      </QueryState>
    </>
  );
}
