import { useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Button, ErrorMessage, Modal, Textarea } from '@/components/ui';
import { useAuth } from '@/features/auth/AuthProvider';
import { useAction } from '@/lib/hooks';
import { appointmentsApi } from '@/api/appointments';
import { date, now, dayjs, today } from '@/lib/dates';
import SlotPicker from './SlotPicker';

export default function AppointmentActions({ appointment }) {
  const { user } = useAuth();
  const client = useQueryClient();
  const [mode, setMode] = useState(null);
  const [reason, setReason] = useState('');
  const [selectedDate, setSelectedDate] = useState(
    date(appointment.starts_at, 'YYYY-MM-DD') >= today()
      ? date(appointment.starts_at, 'YYYY-MM-DD')
      : today(),
  );
  const [slot, setSlot] = useState(null);
  const action = useAction(async () => {
    if (mode === 'cancel')
      return appointmentsApi.cancel(appointment.id, { cancellation_reason: reason || null });
    if (mode === 'reschedule')
      return appointmentsApi.reschedule(appointment.id, { starts_at: slot.starts_at });
    return appointmentsApi.status(appointment.id, mode);
  }, ['appointments', 'availability', 'notifications', 'dashboard', 'occupancy']);
  const patientWindow =
    user.role !== 'patient' || dayjs(appointment.starts_at).diff(now(), 'minute', true) >= 120;
  const statusAllowed =
    user.role !== 'patient' &&
    appointment.status === 'confirmed' &&
    !dayjs(appointment.starts_at).isAfter(now());
  const open = (value) => {
    action.reset();
    setReason('');
    setSlot(null);
    setMode(value);
  };
  const submit = async (event) => {
    event.preventDefault();
    try {
      await action.mutateAsync();
      setMode(null);
    } catch (error) {
      if (error.response?.status === 409) {
        setSlot(null);
        await client.invalidateQueries({ queryKey: ['availability'] });
      }
    }
  };
  return (
    <>
      <div className="row wrap">
        <Button
          variant="secondary"
          disabled={!appointment.can_reschedule || !patientWindow}
          onClick={() => open('reschedule')}
        >
          Reprogramar
        </Button>
        <Button
          variant="danger-soft"
          disabled={!appointment.can_cancel || !patientWindow}
          onClick={() => open('cancel')}
        >
          Cancelar cita
        </Button>
        {statusAllowed && (
          <>
            <Button onClick={() => open('completed')}>Marcar atendida</Button>
            <Button variant="secondary" onClick={() => open('no_show')}>
              Registrar inasistencia
            </Button>
          </>
        )}
      </div>
      {user.role === 'patient' && appointment.status === 'confirmed' && !patientWindow && (
        <p className="muted small">El plazo para cancelar o reprogramar es de al menos 2 horas.</p>
      )}
      {mode && (
        <Modal
          title={
            {
              cancel: 'Cancelar cita',
              reschedule: 'Reprogramar cita',
              completed: 'Marcar cita como atendida',
              no_show: 'Registrar inasistencia',
            }[mode]
          }
          onClose={() => setMode(null)}
          busy={action.isPending}
        >
          <form onSubmit={submit}>
            <p>
              {appointment.doctor.name} · {date(appointment.starts_at)}
            </p>
            <ErrorMessage error={action.error} />
            {mode === 'cancel' && (
              <>
                <p>Este horario quedará disponible para otro paciente.</p>
                <Textarea
                  label={`Motivo de cancelación${user.role === 'doctor' ? ' (obligatorio)' : ' (opcional)'}`}
                  value={reason}
                  maxLength={500}
                  minLength={user.role === 'doctor' ? 3 : undefined}
                  required={user.role === 'doctor'}
                  onChange={(event) => setReason(event.target.value)}
                />
              </>
            )}
            {mode === 'reschedule' && (
              <SlotPicker
                doctorId={appointment.doctor.id}
                selectedDate={selectedDate}
                onDateChange={setSelectedDate}
                selectedSlot={slot}
                onSlotChange={(value) => {
                  setSlot(value);
                  action.reset();
                }}
              />
            )}
            {(mode === 'completed' || mode === 'no_show') && (
              <p>
                La cita pasará a estado «{mode === 'completed' ? 'Atendida' : 'No asistió'}». Este
                cambio es definitivo.
              </p>
            )}
            <div className="form-actions">
              <Button variant="secondary" disabled={action.isPending} onClick={() => setMode(null)}>
                Volver
              </Button>
              <Button
                type="submit"
                variant={mode === 'cancel' ? 'danger' : 'primary'}
                loading={action.isPending}
                disabled={mode === 'reschedule' && !slot}
              >
                Confirmar
              </Button>
            </div>
          </form>
        </Modal>
      )}
    </>
  );
}
