import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth, homeForRole } from './AuthProvider';
import { Spinner } from '@/components/ui';

export function ProtectedRoute({ roles, central = false }) {
  const { user, loading } = useAuth();
  const location = useLocation();
  const allowedRoles = central ? ['super_admin'] : roles;

  if (loading) return <Spinner />;
  if (!user) {
    return <Navigate to="/login" state={{ from: location.pathname + location.search }} replace />;
  }
  if (allowedRoles && !allowedRoles.includes(user.role)) {
    return <Navigate to="/forbidden" replace />;
  }
  return <Outlet />;
}

export function RoleHome() {
  const { user } = useAuth();
  return <Navigate to={homeForRole(user?.role)} replace />;
}
