import { Navigate, Outlet, useLocation } from 'react-router-dom';
import { useAuth, homeForRole } from './AuthProvider';
import { Spinner } from '@/components/ui';

export function ProtectedRoute({ roles }) {
  const { user, loading } = useAuth();
  const location = useLocation();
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
