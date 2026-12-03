import { useState } from 'react';
import { Link } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { useForm } from 'react-hook-form';
import {
  Activity,
  CalendarDays,
  Pencil,
  Plus,
  ShieldPlus,
  Stethoscope,
  UsersRound,
} from 'lucide-react';
import { adminApi } from '@/api/admin';
import { catalogApi } from '@/api/catalog';
import { useAuth } from '@/features/auth/AuthProvider';
import { useSpecialties } from '@/features/catalog/CatalogPages';
import { useAction, useDebounce } from '@/lib/hooks';
import { parseApiError } from '@/lib/errors';
import { now } from '@/lib/dates';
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
  Textarea,
  roleLabels,
  statusLabels,
} from '@/components/ui';

function RangeFilter({ filters, onApply, children }) {
  const [from, setFrom] = useState(filters.from);
  const [to, setTo] = useState(filters.to);
  return (
    <Card>
      <form
        className="filter-bar flat"
        onSubmit={(event) => {
          event.preventDefault();
          if (from <= to) onApply({ ...filters, from, to });
        }}
      >
        <Input
          label="Desde"
          type="date"
          required
          value={from}
          max={to || undefined}
          onChange={(event) => setFrom(event.target.value)}
        />
        <Input
          label="Hasta"
          type="date"
          required
          value={to}
          min={from || undefined}
          onChange={(event) => setTo(event.target.value)}
        />
        {children}
        <Button type="submit" variant="secondary">
          Aplicar rango
        </Button>
      </form>
    </Card>
  );
}
const initialRange = () => ({
  from: now().startOf('month').format('YYYY-MM-DD'),
  to: now().endOf('month').format('YYYY-MM-DD'),
});
export function AdminDashboard() {
  const [filters, setFilters] = useState(initialRange);
  const query = useQuery({
    queryKey: ['dashboard', filters],
    queryFn: () => adminApi.dashboard(filters),
  });
  const metrics = query.data;
  return (
    <>
      <PageHeading
        eyebrow="ESPACIO ADMINISTRATIVO"
        title="Vista general"
        description="Una mirada al funcionamiento de MediTurno."
        action={
          <Link to="/admin/appointments" className="button primary">
            <CalendarDays size={18} />
            Ver todas las citas
          </Link>
        }
      />
      <RangeFilter filters={filters} onApply={setFilters} />
      <QueryState query={query}>
        {metrics && (
          <>
            <div className="stats-grid">
              {[
                ['Pacientes registrados', metrics.totals.patients, UsersRound, 'purple'],
                ['Médicos activos', metrics.totals.active_doctors, Stethoscope, 'green'],
                ['Especialidades activas', metrics.totals.active_specialties, ShieldPlus, 'orange'],
                ['Citas de hoy', metrics.totals.appointments_today, CalendarDays, 'blue'],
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
            <div className="dashboard-grid">
              <Card>
                <div className="section-heading">
                  <h2>Citas por estado</h2>
                  <Activity className="muted" size={22} />
                </div>
                <p className="muted">Distribución de consultas dentro del rango seleccionado.</p>
                <div className="status-chart">
                  {Object.entries(statusLabels).map(([status, label]) => {
                    const value = metrics.appointments_by_status[status] || 0;
                    const total = Object.values(metrics.appointments_by_status).reduce(
                      (sum, n) => sum + Number(n),
                      0,
                    );
                    return (
                      <div key={status}>
                        <div className="spread row">
                          <Badge status={status}>{label}</Badge>
                          <strong>{value}</strong>
                        </div>
                        <progress
                          aria-label={`${label}: ${value} de ${total}`}
                          max={Math.max(total, 1)}
                          value={value}
                        />
                      </div>
                    );
                  })}
                </div>
              </Card>
              <Card className="admin-shortcuts">
                <span className="icon-tile">
                  <ShieldPlus size={28} />
                </span>
                <h2>Todo en su lugar</h2>
                <p>
                  Gestiona profesionales, especialidades y cuentas desde tu espacio de
                  administración.
                </p>
                <Link to="/admin/doctors">
                  Administrar médicos <span>→</span>
                </Link>
                <Link to="/admin/users">
                  Administrar usuarios <span>→</span>
                </Link>
                <Link to="/admin/occupancy">
                  Consultar ocupación <span>→</span>
                </Link>
              </Card>
            </div>
          </>
        )}
      </QueryState>
    </>
  );
}
export function OccupancyPage() {
  const [filters, setFilters] = useState(initialRange);
  const [specialty, setSpecialty] = useState('');
  const specialties = useSpecialties();
  const query = useQuery({
    queryKey: ['occupancy', filters],
    queryFn: () => adminApi.occupancy(filters),
  });
  return (
    <>
      <PageHeading
        eyebrow="REPORTES"
        title="Ocupación de agendas"
        description="Compara los turnos ocupados y la capacidad programada por profesional."
      />
      <RangeFilter
        filters={filters}
        onApply={(range) => setFilters({ ...range, specialty_id: specialty || undefined })}
      >
        <Select
          label="Especialidad"
          value={specialty}
          onChange={(event) => setSpecialty(event.target.value)}
        >
          <option value="">Todas las especialidades</option>
          {specialties.data?.data?.map((s) => (
            <option value={s.id} key={s.id}>
              {s.name}
            </option>
          ))}
        </Select>
      </RangeFilter>
      <ErrorMessage error={specialties.error} />
      <QueryState
        query={query}
        empty={query.data?.data?.length === 0}
        emptyTitle="No hay agendas en este rango"
      >
        <Card className="table-card">
          <Table
            rowKey="doctor_id"
            rows={(query.data?.data || []).map((item) => ({ ...item, doctor_id: item.doctor.id }))}
            columns={[
              {
                key: 'doctor',
                label: 'Profesional',
                render: (item) => (
                  <div className="person-cell">
                    <Avatar name={item.doctor.name} />
                    <strong>{item.doctor.name}</strong>
                  </div>
                ),
              },
              { key: 'total_slots', label: 'Turnos programados' },
              { key: 'occupied_slots', label: 'Turnos ocupados' },
              {
                key: 'occupancy_rate',
                label: 'Ocupación',
                render: (item) => (
                  <div className="occupancy-cell">
                    <progress
                      aria-label={`Ocupación de ${item.doctor.name}`}
                      max={100}
                      value={Math.min(item.occupancy_rate, 100)}
                    />
                    <strong>{item.occupancy_rate}%</strong>
                  </div>
                ),
              },
            ]}
          />
        </Card>
      </QueryState>
      <p className="muted small">
        El reporte cuenta las citas confirmadas y atendidas sobre los turnos de la plantilla
        semanal.
      </p>
    </>
  );
}
export function ManageSpecialtiesPage() {
  const query = useSpecialties(true);
  const [editor, setEditor] = useState(null);
  const [toggling, setToggling] = useState(null);
  const action = useAction(catalogApi.toggleSpecialty, ['specialties', 'dashboard']);
  return (
    <>
      <PageHeading
        eyebrow="CATÁLOGO"
        title="Gestionar especialidades"
        description="Organiza las áreas de atención disponibles para los pacientes."
        action={
          <Button onClick={() => setEditor({})}>
            <Plus size={18} />
            Nueva especialidad
          </Button>
        }
      />
      <QueryState query={query} empty={query.data?.data?.length === 0}>
        <Card className="table-card">
          <Table
            rows={query.data?.data || []}
            columns={[
              {
                key: 'name',
                label: 'Especialidad',
                render: (item) => <strong>{item.name}</strong>,
              },
              { key: 'description', label: 'Descripción' },
              {
                key: 'is_active',
                label: 'Estado',
                render: (item) => (
                  <Badge status={item.is_active ? 'active' : 'inactive'}>
                    {item.is_active ? 'Activa' : 'Inactiva'}
                  </Badge>
                ),
              },
              {
                key: 'actions',
                label: 'Acciones',
                render: (item) => (
                  <div className="row wrap">
                    <button
                      className="icon-button"
                      aria-label={`Editar ${item.name}`}
                      onClick={() => setEditor(item)}
                    >
                      <Pencil size={17} />
                    </button>
                    <Button
                      variant="ghost"
                      onClick={() => {
                        action.reset();
                        setToggling(item);
                      }}
                    >
                      {item.is_active ? 'Desactivar' : 'Activar'}
                    </Button>
                  </div>
                ),
              },
            ]}
          />
        </Card>
      </QueryState>
      {editor && <SpecialtyEditor item={editor} onClose={() => setEditor(null)} />}
      {toggling && (
        <Modal
          title={`${toggling.is_active ? 'Desactivar' : 'Activar'} especialidad`}
          onClose={() => setToggling(null)}
          busy={action.isPending}
        >
          <p>
            {toggling.name}:{' '}
            {toggling.is_active
              ? 'dejará de aceptar nuevas reservas. Las citas existentes se conservan.'
              : 'volverá a estar disponible para nuevas reservas.'}
          </p>
          <ErrorMessage error={action.error} />
          <div className="form-actions">
            <Button
              variant="secondary"
              disabled={action.isPending}
              onClick={() => setToggling(null)}
            >
              Volver
            </Button>
            <Button
              loading={action.isPending}
              onClick={async () => {
                try {
                  await action.mutateAsync(toggling);
                  setToggling(null);
                } catch {
                  /* Keep API error visible. */
                }
              }}
            >
              Confirmar
            </Button>
          </div>
        </Modal>
      )}
    </>
  );
}
function SpecialtyEditor({ item, onClose }) {
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm({ defaultValues: item });
  const action = useAction(
    (values) => catalogApi.saveSpecialty(item.id, values),
    ['specialties', 'dashboard'],
  );
  return (
    <Modal
      title={item.id ? 'Editar especialidad' : 'Nueva especialidad'}
      onClose={onClose}
      busy={action.isPending}
    >
      <form
        onSubmit={handleSubmit(async (values) => {
          try {
            await action.mutateAsync(values);
            onClose();
          } catch (error) {
            parseApiError(error, setError);
          }
        })}
      >
        <ErrorMessage error={action.error} />
        <Input
          label="Nombre de la especialidad"
          maxLength={100}
          error={errors.name?.message}
          {...register('name', { required: 'Ingresa el nombre.' })}
        />
        <Textarea
          label="Descripción"
          maxLength={1000}
          error={errors.description?.message}
          {...register('description')}
        />
        <div className="form-actions">
          <Button variant="secondary" disabled={action.isPending} onClick={onClose}>
            Volver
          </Button>
          <Button type="submit" loading={action.isPending}>
            Guardar especialidad
          </Button>
        </div>
      </form>
    </Modal>
  );
}
export function ManageDoctorsPage() {
  const [search, setSearch] = useState('');
  const term = useDebounce(search);
  const [page, setPage] = useState(1);
  const [editor, setEditor] = useState(null);
  const query = useQuery({
    queryKey: ['doctors', 'admin', term, page],
    queryFn: () => catalogApi.doctors({ search: term || undefined, page, include_inactive: 1 }),
  });
  return (
    <>
      <PageHeading
        eyebrow="EQUIPO MÉDICO"
        title="Gestionar médicos"
        description="Administra los perfiles profesionales y sus especialidades."
        action={
          <Button onClick={() => setEditor({})}>
            <Plus size={18} />
            Nuevo médico
          </Button>
        }
      />
      <Card>
        <Input
          label="Buscar médico"
          value={search}
          placeholder="Nombre del profesional…"
          onChange={(event) => {
            setSearch(event.target.value);
            setPage(1);
          }}
        />
      </Card>
      <QueryState query={query} empty={query.data?.data?.length === 0}>
        <Card className="table-card">
          <Table
            rows={query.data?.data || []}
            columns={[
              {
                key: 'name',
                label: 'Profesional',
                render: (item) => (
                  <div className="person-cell">
                    <Avatar name={item.name} />
                    <span>
                      <strong>{item.name}</strong>
                      <small>{item.license_number}</small>
                    </span>
                  </div>
                ),
              },
              {
                key: 'specialties',
                label: 'Especialidades',
                render: (item) => item.specialties?.map((s) => s.name).join(', '),
              },
              {
                key: 'is_active',
                label: 'Estado',
                render: (item) => (
                  <Badge status={item.is_active ? 'active' : 'inactive'}>
                    {item.is_active ? 'Activo' : 'Inactivo'}
                  </Badge>
                ),
              },
              {
                key: 'actions',
                label: 'Acciones',
                render: (item) => (
                  <Button variant="secondary" onClick={() => setEditor(item)}>
                    <Pencil size={16} />
                    Editar
                  </Button>
                ),
              },
            ]}
          />
          <Pagination meta={query.data?.meta} onChange={setPage} />
        </Card>
      </QueryState>
      {editor && <DoctorEditor item={editor} onClose={() => setEditor(null)} />}
    </>
  );
}
function DoctorEditor({ item, onClose }) {
  const specialties = useSpecialties(true);
  const {
    register,
    handleSubmit,
    setError,
    formState: { errors },
  } = useForm({
    defaultValues: {
      ...item,
      specialty_ids: item.specialties?.map((s) => String(s.id)) || [],
      is_active: item.is_active ?? true,
    },
  });
  const action = useAction(
    (values) => catalogApi.saveDoctor(item.id, values),
    ['doctors', 'dashboard', 'users'],
  );
  const submit = async (values) => {
    const selected = values.specialty_ids.map(Number);
    if (!selected.length) {
      setError('specialty_ids', { message: 'Selecciona al menos una especialidad.' });
      return;
    }
    const data = {
      name: values.name,
      license_number: values.license_number,
      phone: values.phone || null,
      bio: values.bio || null,
      specialty_ids: selected,
      ...(item.id
        ? { is_active: values.is_active }
        : { email: values.email, password: values.password }),
    };
    try {
      await action.mutateAsync(data);
      onClose();
    } catch (error) {
      parseApiError(error, setError);
    }
  };
  return (
    <Modal
      title={item.id ? 'Editar médico' : 'Registrar nuevo médico'}
      busy={action.isPending}
      onClose={onClose}
    >
      <form onSubmit={handleSubmit(submit)}>
        <ErrorMessage error={action.error} />
        <Input
          label="Nombre completo"
          maxLength={120}
          error={errors.name?.message}
          {...register('name', { required: 'Ingresa el nombre.' })}
        />
        {!item.id && (
          <>
            <Input
              label="Correo electrónico"
              type="email"
              error={errors.email?.message}
              {...register('email', { required: 'Ingresa el correo.' })}
            />
            <Input
              label="Contraseña inicial"
              type="password"
              autoComplete="new-password"
              error={errors.password?.message}
              {...register('password', {
                required: 'Ingresa una contraseña.',
                minLength: { value: 8, message: 'Usa al menos 8 caracteres.' },
              })}
            />
          </>
        )}
        <div className="form-grid">
          <Input
            label="Registro profesional"
            maxLength={30}
            error={errors.license_number?.message}
            {...register('license_number', { required: 'Ingresa el registro.' })}
          />
          <Input
            label="Teléfono"
            type="tel"
            maxLength={20}
            error={errors.phone?.message}
            {...register('phone')}
          />
        </div>
        <Textarea
          label="Biografía"
          maxLength={2000}
          error={errors.bio?.message}
          {...register('bio')}
        />
        <fieldset className="checkbox-group">
          <legend>Especialidades</legend>
          <QueryState query={specialties}>
            {specialties.data?.data?.map((s) => (
              <label key={s.id}>
                <input
                  type="checkbox"
                  value={String(s.id)}
                  disabled={!s.is_active}
                  {...register('specialty_ids')}
                />
                {s.name}
                {!s.is_active && ' (inactiva)'}
              </label>
            ))}
          </QueryState>
          {errors.specialty_ids && (
            <small className="field-error" role="alert">
              {errors.specialty_ids.message}
            </small>
          )}
        </fieldset>
        {item.id && (
          <label className="checkbox-label">
            <input type="checkbox" {...register('is_active')} />
            Perfil profesional activo
          </label>
        )}
        <div className="form-actions">
          <Button variant="secondary" disabled={action.isPending} onClick={onClose}>
            Volver
          </Button>
          <Button
            type="submit"
            disabled={specialties.isPending || specialties.isError}
            loading={action.isPending}
          >
            Guardar médico
          </Button>
        </div>
      </form>
    </Modal>
  );
}
export function ManageUsersPage() {
  const { user } = useAuth();
  const [search, setSearch] = useState('');
  const term = useDebounce(search);
  const [role, setRole] = useState('');
  const [active, setActive] = useState('');
  const [page, setPage] = useState(1);
  const [editor, setEditor] = useState(null);
  const [target, setTarget] = useState(null);
  const query = useQuery({
    queryKey: ['users', term, role, active, page],
    queryFn: () =>
      adminApi.users({
        search: term || undefined,
        role: role || undefined,
        is_active: active || undefined,
        page,
      }),
  });
  const action = useAction(adminApi.toggleUser, ['users', 'doctors', 'dashboard']);
  return (
    <>
      <PageHeading
        eyebrow="ADMINISTRACIÓN DE CUENTAS"
        title="Usuarios"
        description="Gestiona el acceso de pacientes, médicos y administradores."
        action={
          <Button onClick={() => setEditor({ role: 'patient' })}>
            <Plus size={18} />
            Nuevo usuario
          </Button>
        }
      />
      <Card className="filter-bar">
        <Input
          label="Buscar"
          placeholder="Nombre o correo…"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            setPage(1);
          }}
        />
        <Select
          label="Rol"
          value={role}
          onChange={(event) => {
            setRole(event.target.value);
            setPage(1);
          }}
        >
          <option value="">Todos los roles</option>
          {Object.entries(roleLabels).map(([value, label]) => (
            <option value={value} key={value}>
              {label}
            </option>
          ))}
        </Select>
        <Select
          label="Estado"
          value={active}
          onChange={(event) => {
            setActive(event.target.value);
            setPage(1);
          }}
        >
          <option value="">Todos</option>
          <option value="1">Activos</option>
          <option value="0">Inactivos</option>
        </Select>
      </Card>
      <QueryState query={query} empty={query.data?.data?.length === 0}>
        <Card className="table-card">
          <Table
            rows={query.data?.data || []}
            columns={[
              {
                key: 'name',
                label: 'Usuario',
                render: (item) => (
                  <div className="person-cell">
                    <Avatar name={item.name} />
                    <span>
                      <strong>{item.name}</strong>
                      <small>{item.email}</small>
                    </span>
                  </div>
                ),
              },
              { key: 'role', label: 'Rol', render: (item) => roleLabels[item.role] },
              {
                key: 'is_active',
                label: 'Estado',
                render: (item) => (
                  <Badge status={item.is_active ? 'active' : 'inactive'}>
                    {item.is_active ? 'Activo' : 'Inactivo'}
                  </Badge>
                ),
              },
              {
                key: 'actions',
                label: 'Acciones',
                render: (item) => (
                  <div className="row wrap">
                    <Button variant="ghost" onClick={() => setEditor(item)}>
                      Editar
                    </Button>
                    <Button
                      variant="ghost"
                      disabled={item.id === user.id}
                      onClick={() => {
                        action.reset();
                        setTarget(item);
                      }}
                    >
                      {item.is_active ? 'Desactivar' : 'Activar'}
                    </Button>
                  </div>
                ),
              },
            ]}
          />
          <Pagination meta={query.data?.meta} onChange={setPage} />
        </Card>
      </QueryState>
      {editor && <UserEditor item={editor} onClose={() => setEditor(null)} />}
      {target && (
        <Modal
          title={`${target.is_active ? 'Desactivar' : 'Activar'} usuario`}
          busy={action.isPending}
          onClose={() => setTarget(null)}
        >
          <p>
            {target.name}
            {target.is_active
              ? ' perderá el acceso al sistema y se cerrarán sus sesiones.'
              : ' podrá iniciar sesión nuevamente.'}
          </p>
          <ErrorMessage error={action.error} />
          <div className="form-actions">
            <Button variant="secondary" disabled={action.isPending} onClick={() => setTarget(null)}>
              Volver
            </Button>
            <Button
              loading={action.isPending}
              onClick={async () => {
                try {
                  await action.mutateAsync(target.id);
                  setTarget(null);
                } catch {
                  /* Keep API error visible. */
                }
              }}
            >
              Confirmar
            </Button>
          </div>
        </Modal>
      )}
    </>
  );
}
function UserEditor({ item, onClose }) {
  const {
    register,
    handleSubmit,
    watch,
    setError,
    formState: { errors },
  } = useForm({
    defaultValues: {
      ...item,
      ...item.patient,
      id: item.id,
      password: '',
      birth_date: item.patient?.birth_date || '',
    },
  });
  const role = watch('role');
  const action = useAction((values) => adminApi.saveUser(item.id, values), ['users', 'dashboard']);
  const submit = async (values) => {
    const data = {
      name: values.name,
      email: values.email,
      ...(values.password ? { password: values.password } : {}),
      ...(!item.id ? { role } : {}),
      ...(role === 'patient'
        ? {
            document_number: values.document_number,
            phone: values.phone || null,
            birth_date: values.birth_date || null,
          }
        : {}),
    };
    try {
      await action.mutateAsync(data);
      onClose();
    } catch (error) {
      parseApiError(error, setError);
    }
  };
  return (
    <Modal
      title={item.id ? 'Editar usuario' : 'Crear usuario'}
      onClose={onClose}
      busy={action.isPending}
    >
      <form onSubmit={handleSubmit(submit)}>
        <ErrorMessage error={action.error} />
        <Input
          label="Nombre completo"
          maxLength={255}
          error={errors.name?.message}
          {...register('name', { required: 'Ingresa el nombre.' })}
        />
        <Input
          label="Correo electrónico"
          type="email"
          error={errors.email?.message}
          {...register('email', { required: 'Ingresa el correo.' })}
        />
        <Input
          label={item.id ? 'Nueva contraseña (opcional)' : 'Contraseña inicial'}
          type="password"
          autoComplete="new-password"
          error={errors.password?.message}
          {...register('password', {
            required: !item.id && 'Ingresa una contraseña.',
            minLength: { value: 8, message: 'Usa al menos 8 caracteres.' },
          })}
        />
        {!item.id && (
          <Select label="Rol" {...register('role')}>
            <option value="patient">Paciente</option>
            <option value="admin">Administrador</option>
          </Select>
        )}
        {role === 'patient' && (
          <>
            <Input
              label="Documento de identidad"
              maxLength={30}
              error={errors.document_number?.message}
              {...register('document_number', { required: 'Ingresa el documento.' })}
            />
            <Input
              label="Teléfono"
              type="tel"
              maxLength={30}
              error={errors.phone?.message}
              {...register('phone')}
            />
            <Input
              label="Fecha de nacimiento"
              type="date"
              max={now().subtract(1, 'day').format('YYYY-MM-DD')}
              error={errors.birth_date?.message}
              {...register('birth_date')}
            />
          </>
        )}
        <div className="form-actions">
          <Button variant="secondary" disabled={action.isPending} onClick={onClose}>
            Volver
          </Button>
          <Button type="submit" loading={action.isPending}>
            Guardar usuario
          </Button>
        </div>
      </form>
    </Modal>
  );
}
