import { useEffect, useId, useRef, createContext, useContext, useState, forwardRef } from 'react';
import { AlertCircle, CalendarDays, CheckCircle2, LoaderCircle, X } from 'lucide-react';
import { parseApiError } from '@/lib/errors';

export function Button({
  children,
  variant = 'primary',
  loading,
  className = '',
  type = 'button',
  ...props
}) {
  return (
    <button
      type={type}
      {...props}
      disabled={props.disabled || loading}
      className={`button ${variant} ${className}`}
    >
      {loading && <LoaderCircle size={17} className="spin" />}
      {children}
    </button>
  );
}
export function Field({ label, error, children, hint, className = '' }) {
  const id = useId();
  return (
    <div className={`field ${className}`}>
      <label htmlFor={id}>{label}</label>
      {children(id, error ? `${id}-error` : undefined)}
      {hint && <small>{hint}</small>}
      {error && (
        <small id={`${id}-error`} className="field-error" role="alert">
          {error}
        </small>
      )}
    </div>
  );
}
export const Input = forwardRef(function Input({ label, error, hint, className, ...props }, ref) {
  return (
    <Field {...{ label, error, hint, className }}>
      {(id, description) => (
        <input ref={ref} id={id} aria-invalid={!!error} aria-describedby={description} {...props} />
      )}
    </Field>
  );
});
export const Select = forwardRef(function Select(
  { label, error, children, className, ...props },
  ref,
) {
  return (
    <Field {...{ label, error, className }}>
      {(id, description) => (
        <select ref={ref} id={id} aria-invalid={!!error} aria-describedby={description} {...props}>
          {children}
        </select>
      )}
    </Field>
  );
});
export const Textarea = forwardRef(function Textarea({ label, error, ...props }, ref) {
  return (
    <Field {...{ label, error }}>
      {(id, description) => (
        <textarea
          ref={ref}
          rows={3}
          id={id}
          aria-invalid={!!error}
          aria-describedby={description}
          {...props}
        />
      )}
    </Field>
  );
});
export function Spinner({ label = 'Cargando…' }) {
  return (
    <div className="loading" role="status">
      <LoaderCircle className="spin" size={24} />
      {label}
    </div>
  );
}
export function EmptyState({
  title = 'No hay resultados',
  description = 'Prueba con otros filtros.',
  action,
}) {
  return (
    <div className="empty-state">
      <span className="icon-tile">
        <CalendarDays size={26} />
      </span>
      <h3>{title}</h3>
      <p>{description}</p>
      {action}
    </div>
  );
}
export function ErrorMessage({ error, onRetry }) {
  if (!error) return null;
  const parsed = typeof error === 'string' ? { message: error } : parseApiError(error);
  return (
    <div className="alert error" role="alert">
      <AlertCircle size={19} />
      <div>
        {parsed.message}
        {!!parsed.conflicts?.length && (
          <ul>
            {parsed.conflicts.map((item) => (
              <li key={item.id}>
                Cita #{item.id} · {item.patient} · {item.starts_at}
              </li>
            ))}
          </ul>
        )}
        {onRetry && (
          <button className="text-button" onClick={onRetry}>
            Volver a intentar
          </button>
        )}
      </div>
    </div>
  );
}
export function QueryState({ query, children, empty, emptyTitle, emptyDescription }) {
  if (query.isPending) return <Spinner />;
  if (query.isError) return <ErrorMessage error={query.error} onRetry={() => query.refetch()} />;
  if (empty) return <EmptyState title={emptyTitle} description={emptyDescription} />;
  return children;
}
export const statusLabels = {
  confirmed: 'Confirmada',
  cancelled: 'Cancelada',
  completed: 'Atendida',
  no_show: 'No asistió',
};
export const roleLabels = {
  patient: 'Paciente',
  doctor: 'Médico',
  admin: 'Administrador',
  super_admin: 'Super Admin',
};
export function Badge({ status, children }) {
  return (
    <span className={`badge ${status || ''}`}>
      <span />
      {children || statusLabels[status] || status}
    </span>
  );
}
export function PageHeading({ eyebrow, title, description, action }) {
  return (
    <div className="page-heading">
      <div>
        {eyebrow && <div className="eyebrow">{eyebrow}</div>}
        <h1>{title}</h1>
        {description && <p>{description}</p>}
      </div>
      {action}
    </div>
  );
}
export function Card({ children, className = '' }) {
  return <section className={`card ${className}`}>{children}</section>;
}
export function Avatar({ name = '', large = false }) {
  return (
    <span className={`avatar ${large ? 'large' : ''}`} aria-hidden="true">
      {name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((n) => n[0])
        .join('')
        .toUpperCase()}
    </span>
  );
}
export function Table({ columns, rows, rowKey = 'id' }) {
  return (
    <div className="table-scroll">
      <table>
        <thead>
          <tr>
            {columns.map((column) => (
              <th key={column.key} scope="col">
                {column.label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {rows.map((row) => (
            <tr key={row[rowKey]}>
              {columns.map((column) => (
                <td key={column.key}>{column.render ? column.render(row) : row[column.key]}</td>
              ))}
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}
export function Pagination({ meta, onChange }) {
  if (!meta || meta.last_page <= 1) return null;
  return (
    <nav className="pagination" aria-label="Paginación">
      <small>
        {meta.total} resultados · Página {meta.current_page} de {meta.last_page}
      </small>
      <div className="row">
        <Button
          variant="secondary"
          disabled={meta.current_page <= 1}
          onClick={() => onChange(meta.current_page - 1)}
        >
          Anterior
        </Button>
        <Button
          variant="secondary"
          disabled={meta.current_page >= meta.last_page}
          onClick={() => onChange(meta.current_page + 1)}
        >
          Siguiente
        </Button>
      </div>
    </nav>
  );
}
export function Modal({ title, children, onClose, busy = false }) {
  const ref = useRef(null);
  const titleId = useId();
  useEffect(() => {
    const previous = document.activeElement;
    const dialog = ref.current;
    dialog.showModal();
    return () => {
      dialog.close();
      previous?.focus();
    };
  }, []);
  return (
    <dialog
      ref={ref}
      aria-labelledby={titleId}
      onCancel={(event) => {
        event.preventDefault();
        if (!busy) onClose();
      }}
      onClick={(event) => {
        if (event.target === event.currentTarget && !busy) onClose();
      }}
    >
      <header className="modal-header">
        <h2 id={titleId}>{title}</h2>
        <button
          type="button"
          className="icon-button"
          aria-label="Cerrar"
          disabled={busy}
          onClick={onClose}
        >
          <X size={20} />
        </button>
      </header>
      <div className="modal-body">{children}</div>
    </dialog>
  );
}
const ToastContext = createContext(null);
export function ToastProvider({ children }) {
  const [message, setMessage] = useState('');
  useEffect(() => {
    if (message) {
      const timer = setTimeout(() => setMessage(''), 5000);
      return () => clearTimeout(timer);
    }
  }, [message]);
  return (
    <ToastContext.Provider value={setMessage}>
      {children}
      <div className="toast-region" aria-live="polite">
        {message && (
          <div className="toast">
            <CheckCircle2 size={20} />
            {message}
            <button
              className="icon-button"
              aria-label="Cerrar aviso"
              onClick={() => setMessage('')}
            >
              <X size={16} />
            </button>
          </div>
        )}
      </div>
    </ToastContext.Provider>
  );
}
export const useToast = () => useContext(ToastContext);
