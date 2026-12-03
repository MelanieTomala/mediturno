import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { Bell, CheckCheck } from 'lucide-react';
import { notificationsApi } from '@/api/notifications';
import { useAction } from '@/lib/hooks';
import { date } from '@/lib/dates';
import {
  Badge,
  Button,
  Card,
  ErrorMessage,
  PageHeading,
  Pagination,
  QueryState,
} from '@/components/ui';

const labels = {
  'appointment.confirmed': 'Cita confirmada',
  'appointment.created': 'Nueva cita confirmada',
  'appointment.cancelled': 'Cita cancelada',
  'appointment.rescheduled': 'Cita reprogramada',
  'appointment.completed': 'Cita atendida',
  'appointment.no_show': 'Inasistencia registrada',
  'appointment.status_updated': 'Estado de cita actualizado',
};
export default function NotificationsPage() {
  const [page, setPage] = useState(1);
  const [unread, setUnread] = useState(false);
  const query = useQuery({
    queryKey: ['notifications', { page, unread }],
    queryFn: () => notificationsApi.list({ page, unread: unread ? 1 : undefined }),
  });
  const action = useAction(
    (id) => (id ? notificationsApi.read(id) : notificationsApi.readAll()),
    ['notifications'],
    'Notificaciones actualizadas.',
  );
  return (
    <>
      <PageHeading
        eyebrow="MI CUENTA"
        title="Tus notificaciones"
        description="Las novedades de tus citas, en un solo lugar."
        action={
          <Button variant="secondary" loading={action.isPending} onClick={() => action.mutate()}>
            <CheckCheck size={18} />
            Marcar todas como leídas
          </Button>
        }
      />
      <div className="tabs">
        <button
          className={!unread ? 'selected' : ''}
          onClick={() => {
            setUnread(false);
            setPage(1);
          }}
        >
          Todas
        </button>
        <button
          className={unread ? 'selected' : ''}
          onClick={() => {
            setUnread(true);
            setPage(1);
          }}
        >
          Sin leer{' '}
          {query.data?.meta?.unread_count > 0 && (
            <Badge status="purple">{query.data.meta.unread_count}</Badge>
          )}
        </button>
      </div>
      <ErrorMessage error={action.error} />
      <QueryState
        query={query}
        empty={query.data?.data?.length === 0}
        emptyTitle="Todo al día"
        emptyDescription="Aquí aparecerán las novedades de tus citas."
      >
        <Card className="notification-list">
          {query.data?.data?.map((item) => (
            <article key={item.id} className={`notification-item ${!item.read_at ? 'unread' : ''}`}>
              <span className="icon-tile">
                <Bell size={21} />
              </span>
              <div>
                <h3>{labels[item.type] || 'Actualización de tu cita'}</h3>
                <p>
                  {item.data?.doctor ||
                    item.data?.doctor_name ||
                    `Cita #${item.data?.appointment_id || ''}`}
                  {item.data?.starts_at && ` · ${date(item.data.starts_at)}`}
                </p>
                {item.data?.cancellation_reason && <p>{item.data.cancellation_reason}</p>}
                <small>{date(item.created_at)}</small>
                <div className="row wrap">
                  {item.data?.appointment_id && (
                    <Link to={`/appointments/${item.data.appointment_id}`} className="text-link">
                      Ver cita →
                    </Link>
                  )}
                  {!item.read_at && (
                    <button
                      className="text-button"
                      disabled={action.isPending}
                      onClick={() => action.mutate(item.id)}
                    >
                      Marcar como leída
                    </button>
                  )}
                </div>
              </div>
              {!item.read_at && <span className="unread-dot" aria-label="Sin leer" />}
            </article>
          ))}
        </Card>
        <Pagination meta={query.data?.meta} onChange={setPage} />
      </QueryState>
    </>
  );
}
