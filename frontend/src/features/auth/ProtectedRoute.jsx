import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth, homeForRole } from './AuthProvider';
import { isCentralPath } from '@/lib/tenant';
import { Spinner } from '@/components/ui';

export function ProtectedRoute({ roles, central = false }) {
  const { user, loading, centralUser, centralLoading } = useAuth();
  const location = useLocation();
  const isCentral = central || roles?.includes('super_admin') || isCentralPath(location.pathname);

  if (isCentral) {
    if (centralLoading) return <Spinner />;
    if (!centralUser || centralUser.role !== 'super_admin') {
      return (
        <Navigate
          to="/central/login"
          state={{ from: location.pathname + location.search }}
          replace
        />
      );
    }
    return <Outlet />;
  }

  if (loading) return <Spinner />;
  if (!user)
    return <Navigate to="/login" state={{ from: location.pathname + location.search }} replace />;
  if (roles && !roles.includes(user.role)) return <Navigate to="/forbidden" replace />;
  return <Outlet />;
}

export function RoleHome() {
  const { user } = useAuth();
  return <Navigate to={homeForRole(user?.role)} replace />;
}
