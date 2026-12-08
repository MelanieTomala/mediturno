import { useState } from 'react';
import { Link, useSearchParams } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import {
  ArrowLeft,
  ArrowRight,
  CalendarDays,
  Check,
  CheckCircle2,
  ShieldCheck,
} from 'lucide-react';
import { catalogApi } from '@/api/catalog';
import { appointmentsApi } from '@/api/appointments';
import { useSpecialties } from '@/features/catalog/CatalogPages';
import {
  Avatar,
  Button,
  Card,
  ErrorMessage,
  PageHeading,
  Pagination,
  QueryState,
  Select,
  Textarea,
} from '@/components/ui';
import { today, date } from '@/lib/dates';
import { useAction } from '@/lib/hooks';
import SlotPicker from '../components/SlotPicker';

export default function BookingPage() {
  const [params] = useSearchParams();
  const [step, setStep] = useState(0);
  const [specialtyId, setSpecialtyId] = useState(params.get('specialty_id') || '');
  const [doctorId, setDoctorId] = useState(params.get('doctor_id') || '');
  const [page, setPage] = useState(1);
  const [selectedDate, setSelectedDate] = useState(today());
  const [slot, setSlot] = useState(null);
  const [reason, setReason] = useState('');
  const [result, setResult] = useState(null);
  const client = useQueryClient();
  const specialties = useSpecialties();
  const doctors = useQuery({
    queryKey: ['doctors', 'booking', specialtyId, page],
    queryFn: () => catalogApi.doctors({ specialty_id: specialtyId, page, per_page: 6 }),
    enabled: !!specialtyId,
  });
  const doctor = useQuery({
    queryKey: ['doctors', doctorId],
    queryFn: () => catalogApi.doctor(doctorId),
    enabled: !!doctorId,
  });
  const specialty = specialties.data?.data?.find((s) => String(s.id) === specialtyId);
  const validDoctor =
    doctor.data?.is_active && doctor.data?.specialties?.some((s) => String(s.id) === specialtyId);
  const booking = useAction(
    appointmentsApi.book,
    ['appointments', 'availability', 'notifications', 'dashboard'],
    'Cita reservada correctamente.',
  );
  const confirm = async () => {
    try {
      const appointment = await booking.mutateAsync({
        specialty_id: Number(specialtyId),
        doctor_id: Number(doctorId),
        starts_at: slot.starts_at,
        reason: reason || null,
      });
      setResult(appointment);
    } catch (error) {
      if (error.response?.status === 409) {
        setSlot(null);
        setStep(1);
        await client.invalidateQueries({ queryKey: ['availability'] });
      }
    }
  };
  if (result)
    return (
      <Card className="booking-success">
        <span className="success-icon">
          <CheckCircle2 size={52} />
        </span>
        <span className="eyebrow">TODO LISTO</span>
        <h1>Tu cita está confirmada</h1>
        <p>Hemos reservado este espacio para ti.</p>
        <dl className="summary-list">
          {result.tenant?.name && (
            <div>
              <dt>Clínica</dt>
              <dd>{result.tenant.name}</dd>
            </div>
          )}
          <div>
            <dt>Profesional</dt>
            <dd>{result.doctor.name}</dd>
          </div>
          <div>
            <dt>Especialidad</dt>
            <dd>{result.specialty.name}</dd>
          </div>
          <div>
            <dt>Fecha y hora</dt>
            <dd>{date(result.starts_at)}</dd>
          </div>
          <div>
            <dt>Número de cita</dt>
            <dd>#{result.id}</dd>
          </div>
        </dl>
        <div className="row wrap">
          <Link className="button primary" to={`/appointments/${result.id}`}>
            Ver mi cita
            <ArrowRight size={16} />
          </Link>
          <Link className="button secondary" to="/patient/appointments">
            Mis citas
          </Link>
        </div>
      </Card>
    );
  return (
    <>
      <PageHeading
        eyebrow="UN PASO PARA CUIDARTE"
        title="Reserva tu próxima cita"
        description="Elige al profesional y el momento que mejor se adapten a ti."
      />
      <ol className="booking-steps">
        {['Especialista', 'Fecha y horario', 'Confirmación'].map((label, index) => (
          <li
            key={label}
            className={step === index ? 'current' : step > index ? 'done' : ''}
            aria-current={step === index ? 'step' : undefined}
          >
            <span>{step > index ? <Check size={16} /> : index + 1}</span>
            {label}
          </li>
        ))}
      </ol>
      <div className="booking-layout">
        <Card className="booking-main">
          <ErrorMessage error={booking.error} />
          {step === 0 && (
            <>
              <h2>¿Qué especialista necesitas?</h2>
              <p className="muted">Selecciona una especialidad para conocer a los médicos.</p>
              <Select
                label="Especialidad"
                value={specialtyId}
                onChange={(event) => {
                  setSpecialtyId(event.target.value);
                  setDoctorId('');
                  setPage(1);
                  setSlot(null);
                }}
              >
                <option value="">Selecciona una especialidad</option>
                {specialties.data?.data?.map((s) => (
                  <option value={s.id} key={s.id}>
                    {s.tenant?.name ? `${s.name} · ${s.tenant.name}` : s.name}
                  </option>
                ))}
              </Select>
              <ErrorMessage error={specialties.error} onRetry={() => specialties.refetch()} />
              {specialtyId && (
                <QueryState
                  query={doctors}
                  empty={doctors.data?.data?.length === 0}
                  emptyTitle="No hay médicos disponibles"
                >
                  <div className="doctor-options">
                    {doctors.data?.data?.map((item) => (
                      <button
                        type="button"
                        key={item.id}
                        aria-pressed={doctorId === String(item.id)}
                        className={`doctor-option ${doctorId === String(item.id) ? 'selected' : ''}`}
                        onClick={() => {
                          setDoctorId(String(item.id));
                          setSlot(null);
                        }}
                      >
                        <Avatar name={item.name} />
                        <span>
                          <strong>{item.name}</strong>
                          <small>
                            {item.tenant?.name
                              ? `${item.tenant.name} · Registro ${item.license_number}`
                              : `Registro ${item.license_number}`}
                          </small>
                        </span>
                        {doctorId === String(item.id) && <CheckCircle2 size={20} />}
                      </button>
                    ))}
                  </div>
                  <Pagination meta={doctors.data?.meta} onChange={setPage} />
                </QueryState>
              )}
              <ErrorMessage error={doctor.error} />
              <div className="form-actions">
                <Button
                  disabled={!validDoctor || doctor.isFetching}
                  onClick={() => {
                    booking.reset();
                    setStep(1);
                  }}
                >
                  Elegir horario
                  <ArrowRight size={17} />
                </Button>
              </div>
            </>
          )}
          {step === 1 && (
            <>
              <h2>Un momento para tu salud</h2>
              <p className="muted">
                Los horarios se consultan directamente en la agenda del profesional.
              </p>
              <SlotPicker
                doctorId={doctorId}
                selectedDate={selectedDate}
                onDateChange={setSelectedDate}
                selectedSlot={slot}
                onSlotChange={(value) => {
                  setSlot(value);
                  booking.reset();
                }}
              />
              <div className="form-actions spread">
                <Button variant="secondary" onClick={() => setStep(0)}>
                  <ArrowLeft size={16} />
                  Volver
                </Button>
                <Button disabled={!slot} onClick={() => setStep(2)}>
                  Continuar
                  <ArrowRight size={16} />
                </Button>
              </div>
            </>
          )}
          {step === 2 && (
            <>
              <h2>Revisa los detalles de tu cita</h2>
              <p>Comprueba el horario antes de confirmar la reserva.</p>
              <dl className="summary-list">
                {(doctor.data?.tenant?.name || specialty?.tenant?.name) && (
                  <div>
                    <dt>Clínica</dt>
                    <dd>{doctor.data?.tenant?.name || specialty?.tenant?.name}</dd>
                  </div>
                )}
                <div>
                  <dt>Profesional</dt>
                  <dd>{doctor.data?.name}</dd>
                </div>
                <div>
                  <dt>Especialidad</dt>
                  <dd>{specialty?.name}</dd>
                </div>
                <div>
                  <dt>Fecha y hora</dt>
                  <dd>{date(slot?.starts_at)}</dd>
                </div>
                <div>
                  <dt>Hasta</dt>
                  <dd>{date(slot?.ends_at, 'HH:mm')}</dd>
                </div>
              </dl>
              <Textarea
                label="Motivo de la consulta (opcional)"
                maxLength={500}
                placeholder="Por ejemplo: consulta de control"
                value={reason}
                onChange={(event) => setReason(event.target.value)}
              />
              <p className="muted small">
                Puedes cancelar o reprogramar hasta 2 horas antes de la cita.
              </p>
              <div className="form-actions spread">
                <Button variant="secondary" disabled={booking.isPending} onClick={() => setStep(1)}>
                  <ArrowLeft size={16} />
                  Volver
                </Button>
                <Button loading={booking.isPending} onClick={confirm}>
                  Confirmar reserva
                  <CheckCircle2 size={18} />
                </Button>
              </div>
            </>
          )}
        </Card>
        <aside className="booking-aside">
          <Card>
            <span className="icon-tile">
              <CalendarDays size={24} />
            </span>
            <h3>Tu consulta</h3>
            <dl className="summary-list compact">
              {(doctor.data?.tenant?.name || specialty?.tenant?.name) && (
                <div>
                  <dt>Clínica</dt>
                  <dd>{doctor.data?.tenant?.name || specialty?.tenant?.name}</dd>
                </div>
              )}
              <div>
                <dt>Especialidad</dt>
                <dd>{specialty?.name || 'Por seleccionar'}</dd>
              </div>
              <div>
                <dt>Profesional</dt>
                <dd>{doctor.data?.name || 'Por seleccionar'}</dd>
              </div>
              <div>
                <dt>Horario</dt>
                <dd>{slot ? date(slot.starts_at) : 'Por seleccionar'}</dd>
              </div>
            </dl>
          </Card>
          <div className="booking-note">
            <ShieldCheck size={21} />
            <p>
              La confirmación es inmediata. Si otro paciente elige el mismo turno, te mostraremos
              los horarios actualizados.
            </p>
          </div>
        </aside>
      </div>
    </>
  );
}
