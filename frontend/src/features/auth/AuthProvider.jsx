import { createContext, useContext, useEffect, useState, useCallback, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { authApi } from '@/api/auth';
import { TOKEN_KEY } from '@/api/client';
import { applyClinicBranding, resetClinicBranding } from '@/lib/tenant';
import { ErrorMessage, Button, Spinner } from '@/components/ui';

const AuthContext = createContext(null);

export const homeForRole = (role) =>
  ({ admin: '/admin', doctor: '/doctor', patient: '/patient', super_admin: '/central' })[role] ||
  '/';

export function AuthProvider({ children }) {
  const client = useQueryClient();
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  const loadGen = useRef(0);
  const invalidateLoads = useCallback(() => {
    loadGen.current++;
  }, []);

  const clearSession = useCallback(() => {
    loadGen.current++;
    localStorage.removeItem(TOKEN_KEY);
    setUser(null);
    setError(null);
    setLoading(false);
    client.clear();
  }, [client]);

  const load = useCallback(async () => {
    const current = ++loadGen.current;
    setLoading(true);
    setError(null);

    if (!localStorage.getItem(TOKEN_KEY)) {
      if (current === loadGen.current) {
        setUser(null);
        setLoading(false);
      }
      return;
    }

    try {
      const me = await authApi.me();
      if (current === loadGen.current) setUser(me);
    } catch (cause) {
      if (current === loadGen.current) {
        const status = cause?.response?.status;
        if (status === 401 || status === 403) {
          localStorage.removeItem(TOKEN_KEY);
          setUser(null);
        } else {
          setError(cause);
        }
      }
    } finally {
      if (current === loadGen.current) setLoading(false);
    }
  }, []);

  useEffect(() => {
    load();
  }, [load]);

  useEffect(() => {
    if (user?.tenant && (user.role === 'admin' || user.role === 'doctor')) {
      applyClinicBranding(user.tenant);
    } else {
      resetClinicBranding();
    }
  }, [user]);

  useEffect(() => {
    const onUnauthenticated = () => {
      clearSession();
    };
    const onStorage = (event) => {
      if (event.key === TOKEN_KEY) {
        setUser(null);
        client.clear();
        load();
      }
    };

    window.addEventListener('mediturno:unauthenticated', onUnauthenticated);
    window.addEventListener('storage', onStorage);
    return () => {
      invalidateLoads();
      window.removeEventListener('mediturno:unauthenticated', onUnauthenticated);
      window.removeEventListener('storage', onStorage);
    };
  }, [clearSession, client, invalidateLoads, load]);

  const authenticate = async (method, values) => {
    const result = await authApi[method](values);
    client.clear();
    loadGen.current++;
    localStorage.setItem(TOKEN_KEY, result.token);
    setUser(result.user);
    setError(null);
    setLoading(false);
    return result.user;
  };

  const login = (values) => authenticate('login', values);

  const logout = async () => {
    try {
      await authApi.logout();
    } finally {
      clearSession();
    }
  };

  return (
    <AuthContext.Provider value={{ user, loading, login, authenticate, logout, setUser }}>
      {loading ? (
        <Spinner label="Preparando MediTurno…" />
      ) : error ? (
        <div className="auth-recovery">
          <ErrorMessage error={error} onRetry={load} />
          <Button onClick={clearSession} variant="secondary">
            Volver al inicio
          </Button>
        </div>
      ) : (
        children
      )}
    </AuthContext.Provider>
  );
}

export const useAuth = () => useContext(AuthContext);
