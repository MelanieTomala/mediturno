import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { Pencil, Plus, Trash2, LockKeyhole } from 'lucide-react';
import { schedulesApi } from '@/api/schedules';
import { useAuth } from '@/features/auth/AuthProvider';
import DoctorSelect from '@/features/doctors/DoctorSelect';
import { useAction } from '@/lib/hooks';
import { date, localDateTimeToISO, weekdays } from '@/lib/dates';
import { parseApiError } from '@/lib/errors';
import {
  Badge,
  Button,
  Card,
  ErrorMessage,
  Input,
  Modal,
  PageHeading,
  QueryState,
  Select,
  Table,
} from '@/components/ui';
import { scheduleConflict } from './rules';

export default function SchedulesPage() {
  const { user } = useAuth();
  const [doctorId, setDoctorId] = useState(user.doctor?.id ? String(user.doctor.id) : '');
  return (
    <>
      <PageHeading
        eyebrow="DISPONIBILIDAD MÉDICA"
        title="Horarios y bloqueos"
        description="Organiza tu semana y reserva los espacios en los que no atenderás."
      />
      {user.role === 'admin' && (
        <Card>
          <DoctorSelect value={doctorId} onChange={setDoctorId} />
        </Card>
      )}
      {doctorId ? (
        <ScheduleManager key={doctorId} doctorId={doctorId} />
      ) : (
        <Card>
          <p>Selecciona un profesional para gestionar su disponibilidad.</p>
        </Card>
      )}
    </>
  );
}
function ScheduleManager({ doctorId }) {
  const [editor, setEditor] = useState(null);
  const [deleting, setDeleting] = useState(null);
  const query = useQuery({
    queryKey: ['schedules', doctorId],
    queryFn: () => schedulesApi.list(doctorId),
  });
  const blocks = useQuery({
    queryKey: ['blocks', doctorId],
    queryFn: () => schedulesApi.blocks(doctorId),
  });
  const remove = useAction(
    (item) =>
      item.kind === 'block' ? schedulesApi.removeBlock(item.id) : schedulesApi.remove(item.id),
    ['schedules', 'blocks', 'availability', 'occupancy'],
  );
  const beginDelete = (item, kind) => {
    remove.reset();
    setDeleting({ ...item, kind });
  };
  return (
    <>
      <div className="section-heading">
        <h2>Plantilla semanal</h2>
        <Button onClick={() => setEditor({ kind: 'schedule' })}>
          <Plus size={17} />
          Agregar horario
        </Button>
      </div>
      <p className="muted">Las franjas semanales generan automáticamente los turnos de consulta.</p>
      <QueryState
        query={query}
        empty={query.data?.data?.length === 0}
        emptyTitle="Aún no hay horarios"
        emptyDescription="Agrega tu primera franja para habilitar la reserva de citas."
      >
        <Card className="table-card">
          <Table
            rows={query.data?.data || []}
            columns={[
              {
                key: 'weekday',
                label: 'Día',
                render: (item) => <strong>{weekdays[item.weekday]}</strong>,
              },
              { key: 'start_time', label: 'Inicio' },
              { key: 'end_time', label: 'Fin' },
              {
                key: 'slot_minutes',
                label: 'Duración',
                render: (item) => <Badge status="purple">{item.slot_minutes} minutos</Badge>,
              },
              {
                key: 'actions',
                label: 'Acciones',
                render: (item) => (
                  <div className="row">
                    <button
                      className="icon-button"
                      aria-label={`Editar horario de ${weekdays[item.weekday]} ${item.start_time}`}
                      onClick={() => setEditor({ ...item, kind: 'schedule' })}
                    >
                      <Pencil size={17} />
                    </button>
                    <button
                      className="icon-button danger-text"
                      aria-label={`Eliminar horario de ${weekdays[item.weekday]} ${item.start_time}`}
                      onClick={() => beginDelete(item, 'schedule')}
                    >
                      <Trash2 size={17} />
                    </button>
                  </div>
                ),
              },
            ]}
          />
        </Card>
      </QueryState>
      <div className="section-heading">
        <h2>Bloqueos de agenda</h2>
        <Button variant="secondary" onClick={() => setEditor({ kind: 'block' })}>
          <LockKeyhole size={17} />
          Crear bloqueo
        </Button>
      </div>
      <QueryState
        query={blocks}
        empty={blocks.data?.data?.length === 0}
        emptyTitle="Sin bloqueos de agenda"
        emptyDescription="Los períodos sin atención aparecerán aquí."
      >
        <Card className="table-card">
          <Table
            rows={blocks.data?.data || []}
            columns={[
              { key: 'starts_at', label: 'Desde', render: (item) => date(item.starts_at) },
              { key: 'ends_at', label: 'Hasta', render: (item) => date(item.ends_at) },
              { key: 'reason', label: 'Motivo', render: (item) => item.reason || 'Sin motivo' },
              {
                key: 'actions',
                label: 'Acciones',
                render: (item) => (
                  <button
                    className="icon-button danger-text"
                    aria-label="Eliminar bloqueo"
                    onClick={() => beginDelete(item, 'block')}
                  >
                    <Trash2 size={17} />
                  </button>
                ),
              },
            ]}
          />
        </Card>
      </QueryState>
      {editor && (
        <ScheduleEditor
          item={editor}
          doctorId={doctorId}
          rows={query.data?.data || []}
          onClose={() => setEditor(null)}
        />
      )}
      {deleting && (
        <Modal
          title={deleting.kind === 'block' ? 'Eliminar bloqueo' : 'Eliminar horario'}
          busy={remove.isPending}
          onClose={() => setDeleting(null)}
        >
          <p>
            Se actualizará la disponibilidad del profesional. Las citas confirmadas en conflicto
            impedirán eliminar una franja.
          </p>
          <ErrorMessage error={remove.error} />
          <div className="form-actions">
            <Button
              variant="secondary"
              disabled={remove.isPending}
              onClick={() => setDeleting(null)}
            >
              Volver
            </Button>
            <Button
              variant="danger"
              loading={remove.isPending}
              onClick={async () => {
                try {
                  await remove.mutateAsync(deleting);
                  setDeleting(null);
                } catch {
                  /* Conflict remains visible in the dialog. */
                }
              }}
            >
              Eliminar
            </Button>
          </div>
        </Modal>
      )}
    </>
  );
}
function ScheduleEditor({ item, doctorId, rows, onClose }) {
  const isBlock = item.kind === 'block';
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm({
    defaultValues: isBlock
      ? {}
      : { weekday: 1, start_time: '08:00', end_time: '12:00', slot_minutes: 30, ...item },
  });
  const [localError, setLocalError] = useState(null);
  const action = useAction(
    (values) =>
      isBlock ? schedulesApi.block(doctorId, values) : schedulesApi.save(doctorId, item.id, values),
    ['schedules', 'blocks', 'availability', 'occupancy'],
  );
  const submit = async (values) => {
    setLocalError(null);
    if (isBlock) {
      if (values.starts_at >= values.ends_at) {
        setLocalError('El fin del bloqueo debe ser posterior a su inicio.');
        return;
      }
      values = {
        ...values,
        starts_at: localDateTimeToISO(values.starts_at),
        ends_at: localDateTimeToISO(values.ends_at),
      };
    } else {
      values = {
        weekday: Number(values.weekday),
        start_time: values.start_time,
        end_time: values.end_time,
        slot_minutes: Number(values.slot_minutes),
      };
      const conflict = scheduleConflict(values, rows, item.id);
      if (conflict) {
        setLocalError(conflict);
        return;
      }
    }
    try {
      await action.mutateAsync(values);
      onClose();
    } catch (error) {
      parseApiError(error, setError);
    }
  };
  return (
    <Modal
      title={
        isBlock
          ? 'Crear bloqueo de agenda'
          : item.id
            ? 'Editar horario semanal'
            : 'Agregar horario semanal'
      }
      busy={action.isPending}
      onClose={onClose}
    >
      <form onSubmit={handleSubmit(submit)}>
        <ErrorMessage error={localError || action.error} />
        {isBlock ? (
          <>
            <p className="muted">Fecha y hora de Ecuador continental (UTC−5).</p>
            <Input
              label="Inicio del bloqueo"
              type="datetime-local"
              error={errors.starts_at?.message}
              {...register('starts_at', { required: 'Selecciona el inicio.' })}
            />
            <Input
              label="Fin del bloqueo"
              type="datetime-local"
              error={errors.ends_at?.message}
              {...register('ends_at', { required: 'Selecciona el fin.' })}
            />
            <Input
              label="Motivo (opcional)"
              maxLength={255}
              error={errors.reason?.message}
              {...register('reason')}
            />
          </>
        ) : (
          <>
            <Select label="Día de la semana" {...register('weekday')}>
              {weekdays.map((label, i) => (
                <option value={i} key={label}>
                  {label}
                </option>
              ))}
            </Select>
            <div className="form-grid">
              <Input
                label="Hora de inicio"
                type="time"
                error={errors.start_time?.message}
                {...register('start_time', { required: 'Ingresa la hora.' })}
              />
              <Input
                label="Hora de fin"
                type="time"
                error={errors.end_time?.message}
                {...register('end_time', { required: 'Ingresa la hora.' })}
              />
            </div>
            <Select
              label="Duración del turno"
              error={errors.slot_minutes?.message}
              {...register('slot_minutes')}
            >
              {[15, 20, 30, 45, 60].map((minutes) => (
                <option key={minutes} value={minutes}>
                  {minutes} minutos
                </option>
              ))}
            </Select>
          </>
        )}
        <div className="form-actions">
          <Button variant="secondary" disabled={action.isPending} onClick={onClose}>
            Volver
          </Button>
          <Button type="submit" loading={action.isPending}>
            Guardar
          </Button>
        </div>
      </form>
    </Modal>
  );
}
