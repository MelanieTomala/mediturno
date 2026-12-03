import { createContext, useContext, useEffect, useState, useCallback, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { authApi } from '@/api/auth';
import { TOKEN_KEY } from '@/api/client';
import { ErrorMessage, Button, Spinner } from '@/components/ui';

const AuthContext = createContext(null);
export const homeForRole = (role) =>
  ({ admin: '/admin', doctor: '/doctor', patient: '/patient' })[role] || '/';
export function AuthProvider({ children }) {
  const client = useQueryClient();
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);
  const generation = useRef(0);
  const invalidateLoad = useCallback(() => {
    generation.current++;
  }, []);
  const clear = useCallback(() => {
    generation.current++;
    localStorage.removeItem(TOKEN_KEY);
    setUser(null);
    setError(null);
    setLoading(false);
    client.clear();
  }, [client]);
  const load = useCallback(async () => {
    const current = ++generation.current;
    setLoading(true);
    setError(null);
    if (!localStorage.getItem(TOKEN_KEY)) {
      setLoading(false);
      return;
    }
    try {
      const me = await authApi.me();
      if (current === generation.current) setUser(me);
    } catch (cause) {
      if (current === generation.current) setError(cause);
    } finally {
      if (current === generation.current) setLoading(false);
    }
  }, []);
  useEffect(() => {
    load();
    const storage = (event) => {
      if (event.key === TOKEN_KEY) {
        setUser(null);
        client.clear();
        load();
      }
    };
    window.addEventListener('mediturno:unauthenticated', clear);
    window.addEventListener('storage', storage);
    return () => {
      invalidateLoad();
      window.removeEventListener('mediturno:unauthenticated', clear);
      window.removeEventListener('storage', storage);
    };
  }, [load, clear, client, invalidateLoad]);
  const authenticate = async (method, values) => {
    const result = await authApi[method](values);
    client.clear();
    generation.current++;
    localStorage.setItem(TOKEN_KEY, result.token);
    setUser(result.user);
    setError(null);
    setLoading(false);
    return result.user;
  };
  const logout = async () => {
    try {
      await authApi.logout();
    } finally {
      clear();
    }
  };
  return (
    <AuthContext.Provider value={{ user, loading, authenticate, logout, setUser }}>
      {loading ? (
        <Spinner label="Preparando MediTurno…" />
      ) : error ? (
        <div className="auth-recovery">
          <ErrorMessage error={error} onRetry={load} />
          <Button onClick={clear} variant="secondary">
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
