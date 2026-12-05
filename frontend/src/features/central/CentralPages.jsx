import { useEffect, useState } from 'react';
import { Link, NavLink, Navigate, Outlet, useLocation, useNavigate } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';
import {
  ArrowLeft,
  ArrowRight,
  Building2,
  CalendarDays,
  CheckCircle2,
  HeartPulse,
  LayoutDashboard,
  LogOut,
  Menu,
  PauseCircle,
  Pencil,
  PlayCircle,
  Plus,
  ShieldCheck,
  Stethoscope,
  UserRound,
  UsersRound,
  X,
} from 'lucide-react';
import { centralApi } from '@/api/central';
import { useAuth } from '@/features/auth/AuthProvider';
import { RESERVED_SUBDOMAINS } from '@/lib/tenant';
import { useDebounce } from '@/lib/hooks';
import { parseApiError } from '@/lib/errors';
import { date, now } from '@/lib/dates';
import {
  Avatar,
  Badge,
  Button,
  Card,
  ErrorMessage,
  Input,
  Modal,
  PageHeading,
  Pagination,
  QueryState,
  Select,
  Table,
  useToast,
} from '@/components/ui';

const COMMON_TIMEZONES = [
  'America/Guayaquil',
  'America/Bogota',
  'America/Lima',
  'America/Mexico_City',
  'America/Argentina/Buenos_Aires',
  'America/Santiago',
  'America/New_York',
  'Europe/Madrid',
  'UTC',
];

const HEX_COLOR_REGEX = /^#[0-9a-fA-F]{6}$/;
const SLUG_REGEX = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;

const centralLoginSchema = z.object({
  email: z.string().trim().email('Ingresa un correo válido.'),
  password: z.string().min(1, 'Ingresa tu contraseña.'),
});

const createTenantSchema = z.object({
  name: z.string().trim().min(1, 'Ingresa el nombre de la clínica.').max(120),
  slug: z
    .string()
    .trim()
    .toLowerCase()
    .min(2, 'Usa al menos 2 caracteres.')
    .max(63, 'Máximo 63 caracteres.')
    .regex(SLUG_REGEX, 'Usa solo letras minúsculas, números y guiones.')
    .refine((val) => !RESERVED_SUBDOMAINS.includes(val), 'Este identificador está reservado.'),
  timezone: z.string().trim().min(1, 'Selecciona una zona horaria.'),
  primary_color: z.string().regex(HEX_COLOR_REGEX, 'Usa un color hexadecimal válido (#RRGGBB).'),
  admin_name: z.string().trim().min(1, 'Ingresa el nombre del administrador.').max(120),
  admin_email: z.string().trim().email('Ingresa un correo válido para el administrador.').max(255),
  admin_password: z.string().min(8, 'La contraseña debe tener al menos 8 caracteres.'),
});

const editTenantSchema = z.object({
  name: z.string().trim().min(1, 'Ingresa el nombre de la clínica.').max(120),
  timezone: z.string().trim().min(1, 'Selecciona una zona horaria.'),
  cancellation_min_hours: z.coerce
    .number()
    .int('Debe ser un número entero.')
    .min(0, 'Mínimo 0 horas.')
    .max(72, 'Máximo 72 horas.'),
  booking_max_days_ahead: z.coerce
    .number()
    .int('Debe ser un número entero.')
    .min(1, 'Mínimo 1 día.')
    .max(365, 'Máximo 365 días.'),
  allow_patient_overlap: z.boolean(),
  primary_color: z.string().regex(HEX_COLOR_REGEX, 'Usa un color hexadecimal válido (#RRGGBB).'),
  logo_url: z
    .string()
    .trim()
    .refine(
      (val) => !val || /^https?:\/\/.+/.test(val),
      'Ingresa una URL válida (http:// o https://).',
    ),
});

function mapNestedServerErrors(error, setFieldError, mapping) {
  const parsed = parseApiError(error);
  Object.entries(parsed.fields).forEach(([field, messages]) => {
    const target = mapping[field] || field;
    setFieldError(target, {
      type: 'server',
      message: Array.isArray(messages) ? messages[0] : messages,
    });
  });
  return parsed;
}

export function CentralLoginPage() {
  const { centralUser, centralLogin } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [error, setError] = useState(null);

  useEffect(() => {
    document.title = 'MediTurno Central · Acceso Super Admin';
  }, []);

  const {
    register,
    handleSubmit,
    setError: setFieldError,
    formState: { errors, isSubmitting },
  } = useForm({ resolver: zodResolver(centralLoginSchema) });

  if (centralUser?.role === 'super_admin') {
    return <Navigate to="/central" replace />;
  }

  const submit = async (values) => {
    setError(null);
    try {
      await centralLogin(values);
      const from = location.state?.from;
      navigate(from?.startsWith('/central') && from !== '/central/login' ? from : '/central', {
        replace: true,
      });
    } catch (cause) {
      parseApiError(cause, setFieldError);
      setError(cause);
    }
  };

  return (
    <div className="auth-page">
      <aside className="auth-story">
        <Link className="brand" to="/central/login">
          <span className="brand-mark">
            <HeartPulse />
          </span>
          MediTurno<span className="brand-dot">.</span>
        </Link>
        <div>
          <span className="eyebrow">PORTAL CENTRAL · SUPER ADMIN</span>
          <h1>
            Administración
            <br />
            multi-clínica.
          </h1>
          <p>
            Gestiona clínicas registradas, reglas operativas, branding y disponibilidad global de la
            plataforma.
          </p>
          <div className="auth-illustration">
            <Building2 size={100} strokeWidth={1.1} />
            <span className="floating-card">
              <ShieldCheck size={22} /> Acceso centralizado
            </span>
          </div>
        </div>
        <small>Panel exclusivo para administración de plataforma.</small>
      </aside>
      <main className="auth-main">
        <Link className="back-link" to="/">
          <ArrowLeft size={16} /> Volver al portal de clínica
        </Link>
        <div className="auth-form">
          <span className="eyebrow">ACCESO CENTRAL</span>
          <h1>Inicia sesión como Super Admin</h1>
          <p>Ingresa con tus credenciales globales para administrar las clínicas de MediTurno.</p>
          <form onSubmit={handleSubmit(submit)} noValidate>
            <ErrorMessage error={error} />
            <Input
              label="Correo electrónico"
              type="email"
              autoComplete="email"
              placeholder="superadmin@mediturno.com"
              error={errors.email?.message}
              {...register('email')}
            />
            <Input
              label="Contraseña"
              type="password"
              autoComplete="current-password"
              error={errors.password?.message}
              {...register('password')}
            />
            <Button type="submit" loading={isSubmitting} className="full">
              Ingresar al panel central
              <ArrowRight size={18} />
            </Button>
          </form>
        </div>
      </main>
    </div>
  );
}

export function CentralLayout() {
  const { centralUser, centralLogout } = useAuth();
  const navigate = useNavigate();
  const location = useLocation();
  const [menuOpen, setMenuOpen] = useState(false);
  const [loggingOut, setLoggingOut] = useState(false);

  useEffect(() => {
    setMenuOpen(false);
    window.scrollTo(0, 0);
    document.title = 'MediTurno Central · Administración';
  }, [location.pathname]);

  const signOut = async () => {
    setLoggingOut(true);
    try {
      await centralLogout();
    } catch {
      /* Local session is cleared even when the server is unavailable. */
    } finally {
      setLoggingOut(false);
      navigate('/central/login', { replace: true });
    }
  };

  return (
    <div className="app-shell">
      <a className="skip-link" href="#main-content">
        Ir al contenido
      </a>
      {menuOpen && (
        <button
          className="sidebar-overlay"
          aria-label="Cerrar menú"
          onClick={() => setMenuOpen(false)}
        />
      )}
      <aside className={`sidebar ${menuOpen ? 'open' : ''}`}>
        <div className="sidebar-brand">
          <Link className="brand" to="/central">
            <span className="brand-mark">
              <HeartPulse size={24} />
            </span>
            <span>MediTurno</span>
            <span className="brand-dot">.</span>
          </Link>
          <button
            className="icon-button mobile-only"
            aria-label="Cerrar menú"
            onClick={() => setMenuOpen(false)}
          >
            <X size={20} />
          </button>
        </div>
        <span className="workspace-label">PORTAL CENTRAL</span>
        <nav aria-label="Navegación central">
          <NavLink to="/central" end>
            <LayoutDashboard size={20} />
            Resumen global
          </NavLink>
          <NavLink to="/central/tenants">
            <Building2 size={20} />
            Clínicas
          </NavLink>
        </nav>
        <div className="sidebar-bottom">
          <div className="sidebar-tip">
            <ShieldCheck size={24} />
            <strong>Gobierno multi-tenant</strong>
            <p>Administra clínicas con aislamiento garantizado.</p>
            <Link to="/">Ir al portal de clínica →</Link>
          </div>
          <Button variant="ghost" onClick={signOut} loading={loggingOut}>
            <LogOut size={18} />
            Cerrar sesión
          </Button>
        </div>
      </aside>
      <div className="workspace">
        <header className="app-header">
          <div className="row">
            <button
              className="icon-button mobile-only"
              aria-label="Abrir menú"
              aria-expanded={menuOpen}
              onClick={() => setMenuOpen(true)}
            >
              <Menu size={22} />
            </button>
            <div className="header-context">
              <span>
                MediTurno Central <span className="muted">/ Super Admin</span>
              </span>
              <small>{date(now(), 'dddd, D [de] MMMM')}</small>
            </div>
          </div>
          <div className="row">
            <div className="user-chip">
              <Avatar name={centralUser?.name || 'SA'} />
              <span>
                <strong>{centralUser?.name || 'Super Admin'}</strong>
                <small>Super Admin</small>
              </span>
            </div>
          </div>
        </header>
        <main id="main-content" className="workspace-main">
          <Outlet />
        </main>
        <footer className="app-footer">
          <small>© {now().year()} MediTurno · Panel central de plataforma</small>
          <small>Multi-tenant</small>
        </footer>
      </div>
    </div>
  );
}

export function CentralDashboardPage() {
  const query = useQuery({
    queryKey: ['central', 'metrics'],
    queryFn: centralApi.metrics,
  });

  const totals = query.data?.totals;

  return (
    <>
      <PageHeading
        eyebrow="PORTAL CENTRAL"
        title="Resumen global"
        description="Métricas consolidadas de todas las clínicas registradas en MediTurno."
        action={
          <Link to="/central/tenants" className="button primary">
            <Building2 size={18} />
            Gestionar clínicas
          </Link>
        }
      />
      <QueryState query={query}>
        {totals && (
          <div className="stack">
            <div className="stats-grid">
              {[
                ['Total de clínicas', totals.tenants, Building2, 'purple'],
                ['Clínicas activas', totals.active_tenants, CheckCircle2, 'green'],
                ['Clínicas suspendidas', totals.suspended_tenants, PauseCircle, 'orange'],
                ['Citas totales', totals.appointments, CalendarDays, 'blue'],
              ].map(([label, value, Icon, color]) => (
                <Card className="stat-card" key={label}>
                  <span className={`icon-tile ${color}`}>
                    <Icon size={24} />
                  </span>
                  <div>
                    <small>{label}</small>
                    <strong>{value}</strong>
                  </div>
                </Card>
              ))}
            </div>
            <div className="stats-grid">
              {[
                ['Usuarios registrados', totals.users, UsersRound, 'purple'],
                ['Médicos', totals.doctors, Stethoscope, 'green'],
                ['Pacientes', totals.patients, UserRound, 'blue'],
              ].map(([label, value, Icon, color]) => (
                <Card className="stat-card" key={label}>
                  <span className={`icon-tile ${color}`}>
                    <Icon size={24} />
                  </span>
                  <div>
                    <small>{label}</small>
                    <strong>{value}</strong>
                  </div>
                </Card>
              ))}
            </div>
          </div>
        )}
      </QueryState>
    </>
  );
}

function CreateTenantModal({ onClose, onCreated }) {
  const [error, setError] = useState(null);
  const {
    register,
    handleSubmit,
    setError: setFieldError,
    watch,
    setValue,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(createTenantSchema),
    defaultValues: {
      name: '',
      slug: '',
      timezone: 'America/Guayaquil',
      primary_color: '#696cff',
      admin_name: '',
      admin_email: '',
      admin_password: '',
    },
  });

  const primaryColor = watch('primary_color');

  const submit = async (values) => {
    setError(null);
    try {
      await centralApi.createTenant({
        name: values.name,
        slug: values.slug,
        timezone: values.timezone,
        settings: {
          branding: {
            primary_color: values.primary_color,
          },
        },
        admin: {
          name: values.admin_name,
          email: values.admin_email,
          password: values.admin_password,
        },
      });
      await onCreated();
    } catch (cause) {
      mapNestedServerErrors(cause, setFieldError, {
        'settings.branding.primary_color': 'primary_color',
        'admin.name': 'admin_name',
        'admin.email': 'admin_email',
        'admin.password': 'admin_password',
      });
      setError(cause);
    }
  };

  return (
    <Modal title="Nueva clínica" onClose={onClose} busy={isSubmitting}>
      <form onSubmit={handleSubmit(submit)} noValidate>
        <ErrorMessage error={error} />
        <div className="form-grid">
          <Input
            label="Nombre de la clínica"
            placeholder="Clínica Central"
            error={errors.name?.message}
            {...register('name')}
          />
          <Input
            label="Identificador (slug)"
            placeholder="clinica-central"
            hint="Minúsculas, números y guiones."
            error={errors.slug?.message}
            {...register('slug')}
          />
        </div>
        <div className="form-grid">
          <Select label="Zona horaria" error={errors.timezone?.message} {...register('timezone')}>
            {COMMON_TIMEZONES.map((tz) => (
              <option key={tz} value={tz}>
                {tz}
              </option>
            ))}
          </Select>
          <div className="field">
            <label htmlFor="create-primary-color">Color principal</label>
            <div className="color-input-row">
              <input
                type="color"
                aria-label="Selector de color principal"
                value={HEX_COLOR_REGEX.test(primaryColor) ? primaryColor : '#696cff'}
                onChange={(event) =>
                  setValue('primary_color', event.target.value, { shouldValidate: true })
                }
              />
              <input
                id="create-primary-color"
                type="text"
                aria-invalid={!!errors.primary_color}
                {...register('primary_color')}
              />
            </div>
            {errors.primary_color && (
              <small className="field-error" role="alert">
                {errors.primary_color.message}
              </small>
            )}
          </div>
        </div>
        <hr />
        <h3>Administrador inicial</h3>
        <Input
          label="Nombre del administrador"
          placeholder="Ana Morales"
          error={errors.admin_name?.message}
          {...register('admin_name')}
        />
        <div className="form-grid">
          <Input
            label="Correo del administrador"
            type="email"
            placeholder="admin@clinica.com"
            error={errors.admin_email?.message}
            {...register('admin_email')}
          />
          <Input
            label="Contraseña inicial"
            type="password"
            error={errors.admin_password?.message}
            {...register('admin_password')}
          />
        </div>
        <div className="form-actions">
          <Button variant="secondary" onClick={onClose} disabled={isSubmitting}>
            Cancelar
          </Button>
          <Button type="submit" loading={isSubmitting}>
            Crear clínica
          </Button>
        </div>
      </form>
    </Modal>
  );
}

function EditTenantModal({ tenant, onClose, onUpdated }) {
  const [error, setError] = useState(null);
  const settings = tenant.settings || {};
  const branding = settings.branding || {};

  const {
    register,
    handleSubmit,
    setError: setFieldError,
    watch,
    setValue,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: zodResolver(editTenantSchema),
    defaultValues: {
      name: tenant.name || '',
      timezone: tenant.timezone || 'America/Guayaquil',
      cancellation_min_hours: settings.cancellation_min_hours ?? 2,
      booking_max_days_ahead: settings.booking_max_days_ahead ?? 60,
      allow_patient_overlap: Boolean(settings.allow_patient_overlap),
      primary_color: branding.primary_color || '#696cff',
      logo_url: branding.logo_url || '',
    },
  });

  const primaryColor = watch('primary_color');
  const timezoneOptions = COMMON_TIMEZONES.includes(tenant.timezone)
    ? COMMON_TIMEZONES
    : [tenant.timezone, ...COMMON_TIMEZONES];

  const submit = async (values) => {
    setError(null);
    try {
      await centralApi.updateTenant(tenant.id, {
        name: values.name,
        timezone: values.timezone,
        settings: {
          cancellation_min_hours: values.cancellation_min_hours,
          booking_max_days_ahead: values.booking_max_days_ahead,
          allow_patient_overlap: values.allow_patient_overlap,
          branding: {
            primary_color: values.primary_color,
            logo_url: values.logo_url || null,
          },
        },
      });
      await onUpdated();
    } catch (cause) {
      mapNestedServerErrors(cause, setFieldError, {
        'settings.cancellation_min_hours': 'cancellation_min_hours',
        'settings.booking_max_days_ahead': 'booking_max_days_ahead',
        'settings.allow_patient_overlap': 'allow_patient_overlap',
        'settings.branding.primary_color': 'primary_color',
        'settings.branding.logo_url': 'logo_url',
      });
      setError(cause);
    }
  };

  return (
    <Modal title={`Configurar ${tenant.name}`} onClose={onClose} busy={isSubmitting}>
      <form onSubmit={handleSubmit(submit)} noValidate>
        <ErrorMessage error={error} />
        <div className="form-grid">
          <Input label="Nombre de la clínica" error={errors.name?.message} {...register('name')} />
          <Select label="Zona horaria" error={errors.timezone?.message} {...register('timezone')}>
            {timezoneOptions.map((tz) => (
              <option key={tz} value={tz}>
                {tz}
              </option>
            ))}
          </Select>
        </div>
        <div className="form-grid">
          <Input
            label="Horas mínimas para cancelar"
            type="number"
            min={0}
            max={72}
            error={errors.cancellation_min_hours?.message}
            {...register('cancellation_min_hours')}
          />
          <Input
            label="Días máximos de anticipación"
            type="number"
            min={1}
            max={365}
            error={errors.booking_max_days_ahead?.message}
            {...register('booking_max_days_ahead')}
          />
        </div>
        <label className="checkbox-label">
          <input type="checkbox" {...register('allow_patient_overlap')} />
          Permitir que un paciente tenga citas simultáneas
        </label>
        <div className="form-grid">
          <div className="field">
            <label htmlFor="edit-primary-color">Color principal</label>
            <div className="color-input-row">
              <input
                type="color"
                aria-label="Selector de color principal"
                value={HEX_COLOR_REGEX.test(primaryColor) ? primaryColor : '#696cff'}
                onChange={(event) =>
                  setValue('primary_color', event.target.value, { shouldValidate: true })
                }
              />
              <input
                id="edit-primary-color"
                type="text"
                aria-invalid={!!errors.primary_color}
                {...register('primary_color')}
              />
            </div>
            {errors.primary_color && (
              <small className="field-error" role="alert">
                {errors.primary_color.message}
              </small>
            )}
          </div>
          <Input
            label="URL del logotipo (opcional)"
            type="url"
            placeholder="https://ejemplo.com/logo.png"
            error={errors.logo_url?.message}
            {...register('logo_url')}
          />
        </div>
        <div className="form-actions">
          <Button variant="secondary" onClick={onClose} disabled={isSubmitting}>
            Cancelar
          </Button>
          <Button type="submit" loading={isSubmitting}>
            Guardar configuración
          </Button>
        </div>
      </form>
    </Modal>
  );
}

function ConfirmTenantStatusModal({ tenant, onClose, onConfirmed }) {
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState(null);
  const isSuspending = tenant.status === 'active';

  const confirm = async () => {
    setSubmitting(true);
    setError(null);
    try {
      if (isSuspending) {
        await centralApi.suspendTenant(tenant.id);
      } else {
        await centralApi.activateTenant(tenant.id);
      }
      await onConfirmed(isSuspending);
    } catch (cause) {
      setError(cause);
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <Modal
      title={isSuspending ? 'Suspender clínica' : 'Activar clínica'}
      onClose={onClose}
      busy={submitting}
    >
      <ErrorMessage error={error} />
      <p>
        {isSuspending
          ? `¿Deseas suspender «${tenant.name}»? Sus usuarios no podrán iniciar sesión ni consultar citas mientras esté suspendida.`
          : `¿Deseas reactivar «${tenant.name}»? Sus usuarios volverán a tener acceso inmediato.`}
      </p>
      <div className="form-actions">
        <Button variant="secondary" onClick={onClose} disabled={submitting}>
          Cancelar
        </Button>
        <Button
          variant={isSuspending ? 'danger' : 'primary'}
          onClick={confirm}
          loading={submitting}
        >
          {isSuspending ? 'Confirmar suspensión' : 'Confirmar activación'}
        </Button>
      </div>
    </Modal>
  );
}

export function CentralTenantsPage() {
  const queryClient = useQueryClient();
  const toast = useToast();
  const [search, setSearch] = useState('');
  const [status, setStatus] = useState('');
  const [page, setPage] = useState(1);
  const [createOpen, setCreateOpen] = useState(false);
  const [editing, setEditing] = useState(null);
  const [confirming, setConfirming] = useState(null);

  const debouncedSearch = useDebounce(search, 300);

  const query = useQuery({
    queryKey: ['central', 'tenants', { search: debouncedSearch, status, page }],
    queryFn: () =>
      centralApi.tenants({
        search: debouncedSearch || undefined,
        status: status || undefined,
        page,
      }),
  });

  const rows = query.data?.data || [];

  const refreshAll = async () => {
    await queryClient.invalidateQueries({ queryKey: ['central'] });
  };

  const columns = [
    {
      key: 'name',
      label: 'Clínica',
      render: (row) => (
        <div className="person-cell">
          <span
            className="tenant-color-dot"
            style={{ background: row.settings?.branding?.primary_color || '#696cff' }}
            aria-hidden="true"
          />
          <div>
            <strong>{row.name}</strong>
            <small>{row.slug}</small>
          </div>
        </div>
      ),
    },
    {
      key: 'timezone',
      label: 'Zona horaria',
      render: (row) => row.timezone,
    },
    {
      key: 'status',
      label: 'Estado',
      render: (row) => (
        <Badge status={row.status === 'active' ? 'active' : 'inactive'}>
          {row.status === 'active' ? 'Activa' : 'Suspendida'}
        </Badge>
      ),
    },
    {
      key: 'settings',
      label: 'Reglas',
      render: (row) => {
        const hours = row.settings?.cancellation_min_hours ?? 2;
        const days = row.settings?.booking_max_days_ahead ?? 60;
        return (
          <small>
            Cancelación: {hours}h · Reservas: {days}d
          </small>
        );
      },
    },
    {
      key: 'actions',
      label: 'Acciones',
      render: (row) => (
        <div className="row">
          <Button variant="secondary" onClick={() => setEditing(row)}>
            <Pencil size={15} />
            Editar
          </Button>
          {row.status === 'active' ? (
            <Button variant="danger-soft" onClick={() => setConfirming(row)}>
              <PauseCircle size={15} />
              Suspender
            </Button>
          ) : (
            <Button variant="secondary" onClick={() => setConfirming(row)}>
              <PlayCircle size={15} />
              Activar
            </Button>
          )}
        </div>
      ),
    },
  ];

  return (
    <>
      <PageHeading
        eyebrow="PORTAL CENTRAL"
        title="Clínicas"
        description="Crea nuevas clínicas, ajusta su configuración y gestiona su estado operativo."
        action={
          <Button onClick={() => setCreateOpen(true)}>
            <Plus size={18} />
            Nueva clínica
          </Button>
        }
      />
      <Card>
        <div className="filter-bar flat">
          <Input
            label="Buscar clínica"
            placeholder="Nombre o slug…"
            value={search}
            onChange={(event) => {
              setSearch(event.target.value);
              setPage(1);
            }}
          />
          <Select
            label="Estado"
            value={status}
            onChange={(event) => {
              setStatus(event.target.value);
              setPage(1);
            }}
          >
            <option value="">Todas</option>
            <option value="active">Activas</option>
            <option value="suspended">Suspendidas</option>
          </Select>
        </div>
      </Card>
      <div style={{ height: 20 }} />
      <QueryState
        query={query}
        empty={!rows.length}
        emptyTitle="No se encontraron clínicas"
        emptyDescription="Prueba ajustando los filtros o crea una nueva clínica."
      >
        <Card className="table-card">
          <Table columns={columns} rows={rows} />
          <Pagination meta={query.data?.meta} onChange={setPage} />
        </Card>
      </QueryState>

      {createOpen && (
        <CreateTenantModal
          onClose={() => setCreateOpen(false)}
          onCreated={async () => {
            setCreateOpen(false);
            await refreshAll();
            toast('Clínica creada correctamente.');
          }}
        />
      )}

      {editing && (
        <EditTenantModal
          tenant={editing}
          onClose={() => setEditing(null)}
          onUpdated={async () => {
            setEditing(null);
            await refreshAll();
            toast('Configuración de la clínica actualizada.');
          }}
        />
      )}

      {confirming && (
        <ConfirmTenantStatusModal
          tenant={confirming}
          onClose={() => setConfirming(null)}
          onConfirmed={async (wasSuspended) => {
            setConfirming(null);
            await refreshAll();
            toast(
              wasSuspended
                ? 'Clínica suspendida correctamente.'
                : 'Clínica activada correctamente.',
            );
          }}
        />
      )}
    </>
  );
}
