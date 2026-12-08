import { useState } from 'react';
import { Link, useParams, useSearchParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import {
  ArrowRight,
  Building2,
  CalendarCheck,
  CalendarDays,
  Check,
  HeartPulse,
  Search,
  ShieldCheck,
  Stethoscope,
} from 'lucide-react';
import { catalogApi } from '@/api/catalog';
import { tenantApi } from '@/api/tenant';
import {
  Avatar,
  Badge,
  Card,
  Input,
  PageHeading,
  Pagination,
  QueryState,
  Select,
} from '@/components/ui';
import { useAuth } from '@/features/auth/AuthProvider';
import { useDebounce } from '@/lib/hooks';

export function useTenants() {
  return useQuery({
    queryKey: ['tenants'],
    queryFn: () => tenantApi.list(),
    staleTime: 60000,
  });
}

export function useSpecialties(options = false) {
  const params =
    typeof options === 'boolean'
      ? options
        ? { include_inactive: 1 }
        : undefined
      : {
          ...(options?.include_inactive ? { include_inactive: 1 } : {}),
          ...(options?.tenant_id ? { tenant_id: options.tenant_id } : {}),
        };
  const normalizedParams = params && Object.keys(params).length > 0 ? params : undefined;

  return useQuery({
    queryKey: ['specialties', normalizedParams || null],
    queryFn: () => catalogApi.specialties(normalizedParams),
  });
}

function ClinicBadge({ tenant }) {
  if (!tenant?.name) return null;
  return (
    <span className="clinic-badge">
      <Building2 size={13} aria-hidden="true" />
      {tenant.name}
    </span>
  );
}

export function HomePage() {
  const specialties = useSpecialties();
  return (
    <>
      <section className="hero">
        <div className="hero-copy">
          <span className="hero-label">
            <span /> CUIDARTE EMPIEZA AQUÍ
          </span>
          <h1>
            Una cita a tiempo.
            <br />
            <em>Más tranquilidad</em>
            <br />
            para ti.
          </h1>
          <p>
            Conecta con nuestros especialistas, elige tu horario y reserva tu próxima consulta en
            pocos pasos.
          </p>
          <div className="row wrap">
            <Link to="/doctors" className="button primary">
              Encontrar un médico
              <ArrowRight size={18} />
            </Link>
            <Link to="/specialties" className="button secondary">
              Ver especialidades
            </Link>
          </div>
          <div className="hero-benefits">
            <span>
              <Check size={16} /> Confirmación inmediata
            </span>
            <span>
              <Check size={16} /> Tú eliges el horario
            </span>
          </div>
        </div>
        <div className="hero-art" aria-hidden="true">
          <div className="art-orbit orbit-one" />
          <div className="art-orbit orbit-two" />
          <div className="medical-cross">
            <HeartPulse size={115} strokeWidth={1.5} />
          </div>
          <div className="hero-float float-one">
            <span className="icon-tile green">
              <CalendarCheck />
            </span>
            <div>
              <strong>Tu próxima consulta</strong>
              <small>Todo organizado, en un solo lugar</small>
            </div>
          </div>
          <div className="hero-float float-two">
            <ShieldCheck size={23} />
            <span>Tu bienestar, primero</span>
          </div>
          <span className="art-plus plus-one">+</span>
          <span className="art-plus plus-two">+</span>
        </div>
      </section>
      <section className="home-section">
        <PageHeading
          eyebrow="ENCUENTRA TU ESPECIALIDAD"
          title="Atención para cada etapa de tu vida"
          description="El primer paso es elegir el cuidado que necesitas."
          action={
            <Link to="/specialties" className="text-link">
              Ver todas <ArrowRight size={16} />
            </Link>
          }
        />
        <QueryState query={specialties} empty={specialties.data?.data?.length === 0}>
          <div className="specialty-grid">
            {specialties.data?.data?.slice(0, 4).map((item) => (
              <SpecialtyCard key={item.id} item={item} />
            ))}
          </div>
        </QueryState>
      </section>
      <section className="how-section">
        <span className="eyebrow">ASÍ DE SENCILLO</span>
        <h2>Menos pasos. Más bienestar.</h2>
        <div className="three-grid">
          {[
            [
              Stethoscope,
              '01',
              'Encuentra tu especialista',
              'Explora especialidades y conoce a nuestros profesionales.',
            ],
            [
              CalendarDays,
              '02',
              'Elige tu momento',
              'Consulta los horarios disponibles y selecciona tu turno.',
            ],
            [
              CalendarCheck,
              '03',
              'Listo, tienes tu cita',
              'Recibe la confirmación y gestiona tu consulta desde tu cuenta.',
            ],
          ].map(([Icon, n, title, text]) => (
            <div key={n} className="how-card">
              <span className="step-number">{n}</span>
              <Icon size={30} />
              <h3>{title}</h3>
              <p>{text}</p>
            </div>
          ))}
        </div>
      </section>
    </>
  );
}

function SpecialtyCard({ item }) {
  return (
    <Link to={`/doctors?specialty_id=${item.id}`} className="card specialty-card">
      <span className="icon-tile">
        <HeartPulse size={25} />
      </span>
      <ClinicBadge tenant={item.tenant} />
      <h3>{item.name}</h3>
      <p>{item.description || 'Conoce a nuestros profesionales y encuentra un horario para ti.'}</p>
      <span className="text-link">
        Ver especialistas
        <ArrowRight size={16} />
      </span>
    </Link>
  );
}

export function SpecialtiesPage() {
  const [params, setParams] = useSearchParams();
  const tenantId = params.get('tenant_id') || '';
  const tenants = useTenants();
  const query = useSpecialties({ tenant_id: tenantId || undefined });

  const handleTenantChange = (value) => {
    const next = new URLSearchParams(params);
    if (value) next.set('tenant_id', value);
    else next.delete('tenant_id');
    setParams(next);
  };

  return (
    <>
      <PageHeading
        eyebrow="CATÁLOGO MÉDICO"
        title="Nuestras especialidades"
        description="Encuentra la atención que necesitas para cuidar de ti y de los tuyos."
      />
      <Card className="filter-bar">
        <Building2 size={20} />
        <Select
          label="Clínica"
          value={tenantId}
          onChange={(event) => handleTenantChange(event.target.value)}
        >
          <option value="">Todas las clínicas</option>
          {tenants.data?.data?.map((clinic) => (
            <option value={clinic.id} key={clinic.id}>
              {clinic.name}
            </option>
          ))}
        </Select>
      </Card>
      <QueryState query={query} empty={query.data?.data?.length === 0}>
        <div className="specialty-grid">
          {query.data?.data?.map((item) => (
            <SpecialtyCard key={item.id} item={item} />
          ))}
        </div>
      </QueryState>
    </>
  );
}

export function DoctorsPage() {
  const [params, setParams] = useSearchParams();
  const [search, setSearch] = useState(params.get('search') || '');
  const debounced = useDebounce(search);
  const tenantId = params.get('tenant_id') || '';
  const specialty = params.get('specialty_id') || '';
  const page = Number(params.get('page') || 1);
  const tenants = useTenants();
  const specialties = useSpecialties({ tenant_id: tenantId || undefined });
  const filters = {
    tenant_id: tenantId || undefined,
    specialty_id: specialty || undefined,
    search: debounced || undefined,
    page,
    per_page: 9,
  };
  const query = useQuery({
    queryKey: ['doctors', filters],
    queryFn: () => catalogApi.doctors(filters),
  });
  const change = (key, value) => {
    const next = new URLSearchParams(params);
    if (value) next.set(key, value);
    else next.delete(key);
    if (key === 'tenant_id') next.delete('specialty_id');
    if (key !== 'page') next.delete('page');
    setParams(next);
  };
  return (
    <>
      <PageHeading
        eyebrow="PROFESIONALES PARA TI"
        title="Encuentra a tu médico"
        description="Conoce a nuestros especialistas y reserva tu próxima consulta."
      />
      <Card className="filter-bar">
        <Search size={20} />
        <Input
          label="Buscar médico"
          placeholder="Nombre del profesional…"
          value={search}
          onChange={(event) => {
            setSearch(event.target.value);
            change('search', event.target.value);
          }}
        />
        <Select
          label="Clínica"
          value={tenantId}
          onChange={(event) => change('tenant_id', event.target.value)}
        >
          <option value="">Todas las clínicas</option>
          {tenants.data?.data?.map((clinic) => (
            <option value={clinic.id} key={clinic.id}>
              {clinic.name}
            </option>
          ))}
        </Select>
        <Select
          label="Especialidad"
          value={specialty}
          onChange={(event) => change('specialty_id', event.target.value)}
        >
          <option value="">Todas las especialidades</option>
          {specialties.data?.data?.map((s) => (
            <option value={s.id} key={s.id}>
              {s.tenant?.name && !tenantId ? `${s.name} · ${s.tenant.name}` : s.name}
            </option>
          ))}
        </Select>
      </Card>
      <QueryState
        query={query}
        empty={query.data?.data?.length === 0}
        emptyTitle="No encontramos médicos"
        emptyDescription="Prueba con otro nombre, clínica o especialidad."
      >
        <div className="doctor-grid">
          {query.data?.data?.map((doctor) => (
            <Card key={doctor.id} className="doctor-card">
              <Avatar name={doctor.name} large />
              <div className="row wrap">
                <Badge status="active">Profesional disponible</Badge>
                <ClinicBadge tenant={doctor.tenant} />
              </div>
              <h2>{doctor.name}</h2>
              <p className="doctor-specialty">
                {doctor.specialties?.map((s) => s.name).join(' · ')}
              </p>
              <p className="clamp">
                {doctor.bio || 'Conoce su perfil profesional y consulta los horarios disponibles.'}
              </p>
              <small>Registro profesional: {doctor.license_number}</small>
              <Link className="button secondary full" to={`/doctors/${doctor.id}`}>
                Ver perfil y horarios
                <ArrowRight size={16} />
              </Link>
            </Card>
          ))}
        </div>
        <Pagination meta={query.data?.meta} onChange={(value) => change('page', String(value))} />
      </QueryState>
    </>
  );
}

export function DoctorDetailPage() {
  const { id } = useParams();
  const { user } = useAuth();
  const query = useQuery({ queryKey: ['doctors', id], queryFn: () => catalogApi.doctor(id) });
  const doctor = query.data;
  const bookingPath = `/patient/book?doctor_id=${id}&specialty_id=${doctor?.specialties?.[0]?.id || ''}`;
  return (
    <>
      <Link to="/doctors" className="back-link">
        ← Volver a médicos
      </Link>
      <QueryState query={query}>
        {doctor && (
          <div className="detail-grid">
            <Card className="profile-card">
              <Avatar name={doctor.name} large />
              <h1>{doctor.name}</h1>
              <ClinicBadge tenant={doctor.tenant} />
              <div className="row wrap">
                {doctor.specialties?.map((s) => (
                  <Badge key={s.id} status="purple">
                    {s.name}
                  </Badge>
                ))}
              </div>
              <p>Registro profesional: {doctor.license_number}</p>
              <Badge status={doctor.is_active ? 'active' : 'inactive'}>
                {doctor.is_active ? 'Perfil activo' : 'No disponible'}
              </Badge>
            </Card>
            <Card>
              <h2>Conoce a tu especialista</h2>
              <p className="preserve-lines">
                {doctor.bio || 'Este profesional aún no ha agregado una biografía.'}
              </p>
              {doctor.phone && (
                <p>
                  <strong>Teléfono:</strong> {doctor.phone}
                </p>
              )}
              <hr />
              <h3>Tu próxima consulta, a tu tiempo</h3>
              <p>Selecciona una fecha y consulta los horarios disponibles en tiempo real.</p>
              {doctor.is_active && (!user || user.role === 'patient') && (
                <Link
                  className="button primary"
                  to={user ? bookingPath : '/login'}
                  state={!user ? { from: bookingPath } : undefined}
                >
                  Reservar con este médico
                  <CalendarDays size={18} />
                </Link>
              )}
              {user && user.role !== 'patient' && (
                <p className="muted">Las reservas se realizan desde una cuenta de paciente.</p>
              )}
            </Card>
          </div>
        )}
      </QueryState>
    </>
  );
}
