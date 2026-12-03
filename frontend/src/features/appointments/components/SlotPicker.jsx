import { CalendarDays, RefreshCw } from 'lucide-react';
import { Button, EmptyState, ErrorMessage, Input, Spinner } from '@/components/ui';
import { date, today, maxBookingDate } from '@/lib/dates';
import { useAvailability } from '../hooks/useAppointments';

export default function SlotPicker({
  doctorId,
  selectedDate,
  onDateChange,
  selectedSlot,
  onSlotChange,
}) {
  const query = useAvailability(doctorId, selectedDate);
  return (
    <div className="slot-picker">
      <Input
        label="Fecha de la consulta"
        type="date"
        min={today()}
        max={maxBookingDate()}
        value={selectedDate}
        onChange={(event) => {
          onDateChange(event.target.value);
          onSlotChange(null);
        }}
        hint="Puedes reservar hasta 60 días antes. Horarios de Ecuador continental (UTC−5)."
      />
      <div className="section-heading">
        <h3>
          <CalendarDays size={19} />
          Horarios disponibles
        </h3>
        <Button
          variant="ghost"
          loading={query.isFetching}
          onClick={() => {
            onSlotChange(null);
            query.refetch();
          }}
          disabled={!selectedDate}
        >
          <RefreshCw size={15} />
          Actualizar
        </Button>
      </div>
      {!selectedDate ? (
        <EmptyState
          title="Selecciona una fecha"
          description="Elige el día en que deseas consultar los horarios."
        />
      ) : query.isPending ? (
        <Spinner />
      ) : query.isError ? (
        <ErrorMessage error={query.error} onRetry={() => query.refetch()} />
      ) : query.data?.slots?.length ? (
        <div className="slot-grid" role="group" aria-label="Horarios disponibles">
          {query.data.slots.map((slot) => (
            <button
              type="button"
              key={slot.starts_at}
              aria-pressed={selectedSlot?.starts_at === slot.starts_at}
              disabled={query.isFetching}
              className={`slot ${selectedSlot?.starts_at === slot.starts_at ? 'selected' : ''}`}
              onClick={() => onSlotChange(slot)}
            >
              {date(slot.starts_at, 'HH:mm')}
              <small>{date(slot.ends_at, 'HH:mm')}</small>
            </button>
          ))}
        </div>
      ) : (
        <EmptyState
          title="No hay turnos disponibles"
          description="Prueba con otra fecha para este profesional."
        />
      )}
    </div>
  );
}
