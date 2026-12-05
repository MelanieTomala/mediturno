import { lazy, Suspense, useEffect } from 'react';
import { Link, Outlet, Route, Routes, useLocation } from 'react-router-dom';
import { AppLayout, PublicLayout } from './Layouts';
import { ProtectedRoute, RoleHome } from '@/features/auth/ProtectedRoute';
import { TenantProvider } from '@/features/tenancy/TenantProvider';
import {
  HomePage,
  SpecialtiesPage,
  DoctorsPage,
  DoctorDetailPage,
} from '@/features/catalog/CatalogPages';
import { Spinner } from '@/components/ui';

const AuthPage = lazy(() => import('@/features/auth/AuthPage'));
const ProfilePage = lazy(() => import('@/features/auth/ProfilePage'));
const BookingPage = lazy(() => import('@/features/appointments/containers/BookingPage'));
const AppointmentsPage = lazy(() => import('@/features/appointments/containers/AppointmentsPage'));
const AppointmentDetail = lazy(() =>
  import('@/features/appointments/containers/AppointmentsPage').then((m) => ({
    default: m.AppointmentDetailPage,
  })),
);
const PatientDashboard = lazy(() =>
  import('@/features/appointments/containers/AppointmentsPage').then((m) => ({
    default: m.PatientDashboard,
  })),
);
const SchedulesPage = lazy(() => import('@/features/schedules/SchedulesPage'));
const NotificationsPage = lazy(() => import('@/features/notifications/NotificationsPage'));
const adminPage = (name) =>
  lazy(() => import('@/features/admin/AdminPages').then((module) => ({ default: module[name] })));
const AdminDashboard = adminPage('AdminDashboard');
const ManageSpecialties = adminPage('ManageSpecialtiesPage');
const ManageDoctors = adminPage('ManageDoctorsPage');
const ManageUsers = adminPage('ManageUsersPage');
const Occupancy = adminPage('OccupancyPage');

const centralPage = (name) =>
  lazy(() =>
    import('@/features/central/CentralPages').then((module) => ({ default: module[name] })),
  );
const CentralLoginPage = centralPage('CentralLoginPage');
const CentralLayout = centralPage('CentralLayout');
const CentralDashboardPage = centralPage('CentralDashboardPage');
const CentralTenantsPage = centralPage('CentralTenantsPage');

function TenantBoundary() {
  return (
    <TenantProvider>
      <Outlet />
    </TenantProvider>
  );
}

function StatusPage({ forbidden = false }) {
  return (
    <main className="status-page">
      <span className="eyebrow">
        {forbidden ? 'ACCESO RESTRINGIDO · 403' : 'PÁGINA NO ENCONTRADA · 404'}
      </span>
      <h1>{forbidden ? 'Este espacio pertenece a otro rol' : 'Esta página no está disponible'}</h1>
      <p>
        {forbidden
          ? 'Vuelve a tu panel para continuar con las acciones de tu cuenta.'
          : 'Revisa la dirección o regresa al inicio.'}
      </p>
      <Link className="button primary" to={forbidden ? '/panel' : '/'}>
        Volver {forbidden ? 'a mi panel' : 'al inicio'}
      </Link>
    </main>
  );
}

export default function App() {
  const location = useLocation();
  useEffect(() => {
    window.scrollTo(0, 0);
  }, [location.pathname]);
  return (
    <Suspense fallback={<Spinner label="Cargando página…" />}>
      <Routes>
        <Route path="central/login" element={<CentralLoginPage />} />
        <Route element={<ProtectedRoute central />}>
          <Route path="central" element={<CentralLayout />}>
            <Route index element={<CentralDashboardPage />} />
            <Route path="tenants" element={<CentralTenantsPage />} />
          </Route>
        </Route>

        <Route element={<TenantBoundary />}>
          <Route element={<PublicLayout />}>
            <Route index element={<HomePage />} />
            <Route path="specialties" element={<SpecialtiesPage />} />
            <Route path="doctors" element={<DoctorsPage />} />
            <Route path="doctors/:id" element={<DoctorDetailPage />} />
          </Route>
          <Route path="login" element={<AuthPage />} />
          <Route path="register" element={<AuthPage key="register" register />} />
          <Route element={<ProtectedRoute />}>
            <Route path="panel" element={<RoleHome />} />
            <Route element={<AppLayout />}>
              <Route path="profile" element={<ProfilePage />} />
              <Route path="notifications" element={<NotificationsPage />} />
              <Route path="appointments/:id" element={<AppointmentDetail />} />
              <Route element={<ProtectedRoute roles={['patient']} />}>
                <Route path="patient" element={<PatientDashboard />} />
                <Route path="patient/book" element={<BookingPage />} />
                <Route path="patient/appointments" element={<AppointmentsPage />} />
              </Route>
              <Route element={<ProtectedRoute roles={['doctor']} />}>
                <Route path="doctor" element={<AppointmentsPage agenda />} />
                <Route path="doctor/schedules" element={<SchedulesPage />} />
              </Route>
              <Route element={<ProtectedRoute roles={['admin']} />}>
                <Route path="admin" element={<AdminDashboard />} />
                <Route path="admin/appointments" element={<AppointmentsPage admin />} />
                <Route path="admin/specialties" element={<ManageSpecialties />} />
                <Route path="admin/doctors" element={<ManageDoctors />} />
                <Route path="admin/users" element={<ManageUsers />} />
                <Route path="admin/occupancy" element={<Occupancy />} />
                <Route path="admin/schedules" element={<SchedulesPage />} />
              </Route>
            </Route>
          </Route>
          <Route path="forbidden" element={<StatusPage forbidden />} />
          <Route path="*" element={<StatusPage />} />
        </Route>
      </Routes>
    </Suspense>
  );
}
