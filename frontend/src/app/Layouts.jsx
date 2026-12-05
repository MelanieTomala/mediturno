import { useEffect, useState } from 'react';
import { Link, NavLink, Outlet, useLocation, useNavigate } from 'react-router-dom';
import {
  Bell,
  CalendarDays,
  Clock3,
  HeartPulse,
  LayoutDashboard,
  LogOut,
  Menu,
  Settings2,
  ShieldPlus,
  Stethoscope,
  UserRound,
  UsersRound,
  X,
} from 'lucide-react';
import { useQuery } from '@tanstack/react-query';
import { useAuth, homeForRole } from '@/features/auth/AuthProvider';
import { useTenant } from '@/features/tenancy/TenantProvider';
import { TenantSwitcher } from '@/features/tenancy/TenantSwitcher';
import { Avatar, Button, roleLabels } from '@/components/ui';
import { notificationsApi } from '@/api/notifications';
import { date, now } from '@/lib/dates';

export function Brand({ to = '/', label }) {
  const { tenant } = useTenant();
  const displayName = label || tenant?.name || 'MediTurno';
  const logoUrl = label ? null : tenant?.branding?.logo_url;

  return (
    <Link className="brand" to={to}>
      {logoUrl ? (
        <img className="brand-logo" src={logoUrl} alt={displayName} />
      ) : (
        <span className="brand-mark">
          <HeartPulse size={24} />
        </span>
      )}
      <span className="brand-name">{displayName}</span>
      <span className="brand-dot">.</span>
    </Link>
  );
}

export function PublicLayout() {
  const { user } = useAuth();
  const { tenant } = useTenant();
  return (
    <>
      <header className="public-header">
        <Brand />
        <nav aria-label="Navegación principal">
          <NavLink to="/specialties">Especialidades</NavLink>
          <NavLink to="/doctors">Nuestros médicos</NavLink>
        </nav>
        <div className="row">
          <TenantSwitcher compact />
          {user ? (
            <Link className="button primary" to={homeForRole(user.role)}>
              Mi panel
            </Link>
          ) : (
            <>
              <Link className="login-link" to="/login">
                Iniciar sesión
              </Link>
              <Link className="button primary" to="/register">
                Crear cuenta
              </Link>
            </>
          )}
        </div>
      </header>
      <main id="main-content" className="public-content">
        <Outlet />
      </main>
      <footer className="public-footer">
        <Brand />
        <span>{tenant ? `${tenant.name} · Tu salud, a tu tiempo.` : 'Tu salud, a tu tiempo.'}</span>
        <div className="row public-footer-meta">
          <Link className="text-link" to="/central/login">
            Portal central
          </Link>
          <small>Proyecto académico · Datos ficticios · Ecuador</small>
        </div>
      </footer>
    </>
  );
}

const links = {
  patient: [
    ['/patient', 'Mi resumen', LayoutDashboard],
    ['/patient/book', 'Reservar cita', CalendarDays],
    ['/patient/appointments', 'Mis citas', Clock3],
  ],
  doctor: [
    ['/doctor', 'Mi agenda', CalendarDays],
    ['/doctor/schedules', 'Horarios y bloqueos', Settings2],
  ],
  admin: [
    ['/admin', 'Vista general', LayoutDashboard],
    ['/admin/appointments', 'Todas las citas', CalendarDays],
    ['/admin/specialties', 'Especialidades', ShieldPlus],
    ['/admin/doctors', 'Médicos', Stethoscope],
    ['/admin/users', 'Usuarios', UsersRound],
    ['/admin/occupancy', 'Ocupación', Clock3],
    ['/admin/schedules', 'Horarios y bloqueos', Settings2],
  ],
};

export function AppLayout() {
  const { user, logout } = useAuth();
  const { tenant } = useTenant();
  const navigate = useNavigate();
  const location = useLocation();
  const [menuOpen, setMenuOpen] = useState(false);
  const [loggingOut, setLoggingOut] = useState(false);
  const notifications = useQuery({
    queryKey: ['notifications', 'unread'],
    queryFn: () => notificationsApi.list({ unread: 1, per_page: 1 }),
    refetchInterval: 60000,
  });
  useEffect(() => {
    setMenuOpen(false);
    window.scrollTo(0, 0);
  }, [location.pathname]);
  const signOut = async () => {
    setLoggingOut(true);
    try {
      await logout();
    } catch {
      /* Local session is cleared even when the server is unavailable. */
    } finally {
      setLoggingOut(false);
      navigate('/login', { replace: true });
    }
  };
  const clinicName = tenant?.name || 'MediTurno';
  const clinicTimezone = tenant?.timezone || 'America/Guayaquil';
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
          <Brand />
          <button
            className="icon-button mobile-only"
            aria-label="Cerrar menú"
            onClick={() => setMenuOpen(false)}
          >
            <X size={20} />
          </button>
        </div>
        <span className="workspace-label">ESPACIO {roleLabels[user.role].toUpperCase()}</span>
        <nav aria-label="Panel principal">
          {links[user.role].map(([path, label, Icon], index) => (
            <NavLink key={path} to={path} end={index === 0}>
              <Icon size={20} />
              {label}
            </NavLink>
          ))}
          <span className="nav-divider">MI CUENTA</span>
          <NavLink to="/notifications">
            <Bell size={20} />
            Notificaciones
          </NavLink>
          <NavLink to="/profile">
            <UserRound size={20} />
            Mi perfil
          </NavLink>
        </nav>
        <div className="sidebar-bottom">
          <TenantSwitcher />
          <div className="sidebar-tip">
            <HeartPulse size={25} />
            <strong>Un momento para tu salud</strong>
            <p>Organiza tus consultas con tiempo.</p>
            <Link to="/doctors">Explorar médicos →</Link>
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
                {clinicName} <span className="muted">/ {roleLabels[user.role]}</span>
              </span>
              <small>{date(now(), 'dddd, D [de] MMMM')}</small>
            </div>
          </div>
          <div className="row">
            <span className="timezone-label">{clinicTimezone}</span>
            <Link
              className="notification-button"
              to="/notifications"
              aria-label={`Notificaciones: ${notifications.data?.meta?.unread_count || 0} sin leer`}
            >
              <Bell size={21} />
              {notifications.data?.meta?.unread_count > 0 && (
                <span className="notification-count">{notifications.data.meta.unread_count}</span>
              )}
            </Link>
            <Link to="/profile" className="user-chip">
              <Avatar name={user.name} />
              <span>
                <strong>{user.name}</strong>
                <small>{roleLabels[user.role]}</small>
              </span>
            </Link>
          </div>
        </header>
        <main id="main-content" className="workspace-main">
          <Outlet />
        </main>
        <footer className="app-footer">
          <small>
            © {now().year()} {clinicName} · MediTurno
          </small>
          <small>{clinicTimezone}</small>
        </footer>
      </div>
    </div>
  );
}
