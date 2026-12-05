import { createContext, useContext, useEffect, useState, useCallback, useRef } from 'react';
import { useLocation } from 'react-router-dom';
import { useQueryClient } from '@tanstack/react-query';
import { authApi } from '@/api/auth';
import { centralApi } from '@/api/central';
import {
  CENTRAL_TOKEN_KEY,
  CENTRAL_USER_KEY,
  TENANT_CHANGED_EVENT,
  TENANT_STORAGE_KEY,
  getActiveTenantSlug,
  getTokenKey,
  isCentralPath,
} from '@/lib/tenant';
import { ErrorMessage, Button, Spinner } from '@/components/ui';

const AuthContext = createContext(null);

export const homeForRole = (role) =>
  ({ admin: '/admin', doctor: '/doctor', patient: '/patient', super_admin: '/central' })[role] ||
  '/';

function readStoredCentralUser() {
  try {
    const raw = sessionStorage.getItem(CENTRAL_USER_KEY);
    return raw ? JSON.parse(raw) : null;
  } catch {
    return null;
  }
}

export function AuthProvider({ children }) {
  const client = useQueryClient();
  const location = useLocation();
  const central = isCentralPath(location.pathname);

  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(!central);
  const [error, setError] = useState(null);

  const [centralUser, setCentralUser] = useState(() => readStoredCentralUser());
  const [centralLoading, setCentralLoading] = useState(central);

  const tenantGen = useRef(0);
  const centralGen = useRef(0);
  const invalidateLoads = useCallback(() => {
    tenantGen.current++;
    centralGen.current++;
  }, []);

  const clearTenant = useCallback(() => {
    tenantGen.current++;
    localStorage.removeItem(getTokenKey(getActiveTenantSlug()));
    setUser(null);
    setError(null);
    setLoading(false);
    client.clear();
  }, [client]);

  const clearCentral = useCallback(() => {
    centralGen.current++;
    localStorage.removeItem(CENTRAL_TOKEN_KEY);
    sessionStorage.removeItem(CENTRAL_USER_KEY);
    setCentralUser(null);
    setCentralLoading(false);
    client.clear();
  }, [client]);

  const loadTenant = useCallback(async () => {
    const current = ++tenantGen.current;
    setLoading(true);
    setError(null);
    const tokenKey = getTokenKey(getActiveTenantSlug());
    if (!localStorage.getItem(tokenKey)) {
      if (current === tenantGen.current) {
        setUser(null);
        setLoading(false);
      }
      return;
    }
    try {
      const me = await authApi.me();
      if (current === tenantGen.current) setUser(me);
    } catch (cause) {
      if (current === tenantGen.current) {
        const status = cause?.response?.status;
        if (status === 401 || status === 403) {
          localStorage.removeItem(tokenKey);
          setUser(null);
        } else {
          setError(cause);
        }
      }
    } finally {
      if (current === tenantGen.current) setLoading(false);
    }
  }, []);

  const loadCentral = useCallback(async () => {
    const current = ++centralGen.current;
    setCentralLoading(true);
    if (!localStorage.getItem(CENTRAL_TOKEN_KEY)) {
      if (current === centralGen.current) {
        setCentralUser(null);
        setCentralLoading(false);
      }
      return;
    }
    try {
      await centralApi.metrics();
      if (current === centralGen.current) {
        const stored = readStoredCentralUser();
        setCentralUser(stored || { name: 'Super Admin', email: '', role: 'super_admin' });
      }
    } catch {
      if (current === centralGen.current) {
        localStorage.removeItem(CENTRAL_TOKEN_KEY);
        sessionStorage.removeItem(CENTRAL_USER_KEY);
        setCentralUser(null);
      }
    } finally {
      if (current === centralGen.current) setCentralLoading(false);
    }
  }, []);

  useEffect(() => {
    if (central) {
      loadCentral();
    } else {
      loadTenant();
    }
  }, [central, loadCentral, loadTenant]);

  useEffect(() => {
    const onUnauthenticated = (event) => {
      if (event?.detail?.scope === 'central') {
        clearCentral();
      } else {
        clearTenant();
      }
    };
    const onTenantChanged = () => {
      setUser(null);
      setError(null);
      if (!isCentralPath()) {
        loadTenant();
      }
    };
    const onStorage = (event) => {
      if (event.key === CENTRAL_TOKEN_KEY) {
        setCentralUser(null);
        client.clear();
        if (isCentralPath()) loadCentral();
        return;
      }
      if (event.key === TENANT_STORAGE_KEY || event.key === getTokenKey(getActiveTenantSlug())) {
        setUser(null);
        client.clear();
        if (!isCentralPath()) loadTenant();
      }
    };

    window.addEventListener('mediturno:unauthenticated', onUnauthenticated);
    window.addEventListener(TENANT_CHANGED_EVENT, onTenantChanged);
    window.addEventListener('storage', onStorage);
    return () => {
      invalidateLoads();
      window.removeEventListener('mediturno:unauthenticated', onUnauthenticated);
      window.removeEventListener(TENANT_CHANGED_EVENT, onTenantChanged);
      window.removeEventListener('storage', onStorage);
    };
  }, [clearCentral, clearTenant, client, invalidateLoads, loadCentral, loadTenant]);

  const authenticate = async (method, values) => {
    const result = await authApi[method](values);
    client.clear();
    tenantGen.current++;
    localStorage.setItem(getTokenKey(getActiveTenantSlug()), result.token);
    setUser(result.user);
    setError(null);
    setLoading(false);
    return result.user;
  };

  const logout = async () => {
    try {
      await authApi.logout();
    } finally {
      clearTenant();
    }
  };

  const centralLogin = async (values) => {
    const result = await centralApi.login(values);
    client.clear();
    centralGen.current++;
    localStorage.setItem(CENTRAL_TOKEN_KEY, result.token);
    sessionStorage.setItem(CENTRAL_USER_KEY, JSON.stringify(result.user));
    setCentralUser(result.user);
    setCentralLoading(false);
    return result.user;
  };

  const centralLogout = async () => {
    try {
      await centralApi.logout();
    } finally {
      clearCentral();
    }
  };

  const activeLoading = central ? centralLoading : loading;

  return (
    <AuthContext.Provider
      value={{
        user,
        loading,
        authenticate,
        logout,
        setUser,
        centralUser,
        centralLoading,
        centralLogin,
        centralLogout,
      }}
    >
      {activeLoading ? (
        <Spinner label={central ? 'Preparando portal central…' : 'Preparando MediTurno…'} />
      ) : !central && error ? (
        <div className="auth-recovery">
          <ErrorMessage error={error} onRetry={loadTenant} />
          <Button onClick={clearTenant} variant="secondary">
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
