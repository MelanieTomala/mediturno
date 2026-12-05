import { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Building2, ShieldAlert } from 'lucide-react';
import { tenantApi } from '@/api/tenant';
import {
  DEFAULT_TENANT,
  TENANT_CHANGED_EVENT,
  TENANT_STORAGE_KEY,
  getActiveTenantSlug,
  isCentralPath,
  isSubdomainLocked,
  normalizeTenantSlug,
  setActiveTenantSlug,
} from '@/lib/tenant';
import { TIMEZONE, setSystemTimezone } from '@/lib/dates';
import { Button, ErrorMessage, Spinner } from '@/components/ui';

const DEFAULT_PRIMARY = '#696cff';
const HEX_COLOR_PATTERN = /^#[0-9a-fA-F]{6}$/;

const TenantContext = createContext({
  tenant: null,
  slug: DEFAULT_TENANT,
  isLoading: false,
  isLocked: false,
  switchTenant: () => {},
});

function adjustHexColor(hex, amount) {
  const num = parseInt(hex.slice(1), 16);
  const clamp = (value) => Math.max(0, Math.min(255, value));
  const r = clamp((num >> 16) + amount);
  const g = clamp(((num >> 8) & 0xff) + amount);
  const b = clamp((num & 0xff) + amount);
  return `#${((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1)}`;
}

function mixWithWhite(hex, ratio = 0.88) {
  const num = parseInt(hex.slice(1), 16);
  const blend = (channel) => Math.round(channel + (255 - channel) * ratio);
  const r = blend(num >> 16);
  const g = blend((num >> 8) & 0xff);
  const b = blend(num & 0xff);
  return `#${((1 << 24) + (r << 16) + (g << 8) + b).toString(16).slice(1)}`;
}

function applyBrandingColor(primaryColor) {
  const root = document.documentElement;
  const color = HEX_COLOR_PATTERN.test(primaryColor || '') ? primaryColor : DEFAULT_PRIMARY;
  root.style.setProperty('--primary', color);
  root.style.setProperty('--primary-dark', adjustHexColor(color, -24));
  root.style.setProperty('--primary-soft', mixWithWhite(color, 0.88));
}

function resetBrandingColor() {
  const root = document.documentElement;
  root.style.setProperty('--primary', DEFAULT_PRIMARY);
  root.style.setProperty('--primary-dark', adjustHexColor(DEFAULT_PRIMARY, -24));
  root.style.setProperty('--primary-soft', mixWithWhite(DEFAULT_PRIMARY, 0.88));
}

function TenantRecoveryControl({ currentSlug, onSwitch }) {
  const [target, setTarget] = useState(
    currentSlug === DEFAULT_TENANT ? 'clinica-sur' : DEFAULT_TENANT,
  );
  if (isSubdomainLocked()) return null;

  return (
    <form
      className="tenant-recovery-form"
      onSubmit={(event) => {
        event.preventDefault();
        const normalized = normalizeTenantSlug(target);
        if (normalized) onSwitch(normalized);
      }}
    >
      <input
        type="text"
        aria-label="Identificador de clínica"
        value={target}
        onChange={(event) => setTarget(event.target.value)}
        placeholder="clinica-norte"
      />
      <Button type="submit" variant="primary">
        Cambiar de clínica
      </Button>
    </form>
  );
}

export function TenantNotFoundPage({ slug, onSwitch }) {
  return (
    <main className="status-page">
      <span className="icon-tile">
        <Building2 size={28} />
      </span>
      <span className="eyebrow">CLÍNICA NO ENCONTRADA · 404</span>
      <h1>No encontramos la clínica «{slug}»</h1>
      <p>
        Verifica que el subdominio o identificador de la clínica sea correcto, o cambia a otra
        clínica disponible.
      </p>
      <TenantRecoveryControl currentSlug={slug} onSwitch={onSwitch} />
      <Link className="text-link" to="/central/login">
        Ir al portal central de administración
      </Link>
    </main>
  );
}

export function TenantSuspendedPage({ slug, onSwitch }) {
  return (
    <main className="status-page">
      <span className="icon-tile orange">
        <ShieldAlert size={28} />
      </span>
      <span className="eyebrow">CLÍNICA SUSPENDIDA · 403</span>
      <h1>La clínica «{slug}» está suspendida temporalmente</h1>
      <p>
        El acceso para pacientes, médicos y administradores de esta clínica se encuentra pausado.
        Comunícate con soporte o cambia a otra clínica activa.
      </p>
      <TenantRecoveryControl currentSlug={slug} onSwitch={onSwitch} />
      <Link className="text-link" to="/central/login">
        Ir al portal central de administración
      </Link>
    </main>
  );
}

export function TenantProvider({ children }) {
  const location = useLocation();
  const queryClient = useQueryClient();
  const central = isCentralPath(location.pathname);
  const [slug, setSlug] = useState(() => getActiveTenantSlug());

  useEffect(() => {
    const onTenantChanged = (event) => {
      const next = normalizeTenantSlug(event?.detail?.slug) || getActiveTenantSlug();
      setSlug(next);
    };
    const onStorage = (event) => {
      if (event.key === TENANT_STORAGE_KEY) {
        setSlug(getActiveTenantSlug());
      }
    };
    window.addEventListener(TENANT_CHANGED_EVENT, onTenantChanged);
    window.addEventListener('storage', onStorage);
    return () => {
      window.removeEventListener(TENANT_CHANGED_EVENT, onTenantChanged);
      window.removeEventListener('storage', onStorage);
    };
  }, []);

  const tenantQuery = useQuery({
    queryKey: ['tenant', slug],
    queryFn: tenantApi.current,
    enabled: !central,
    retry: false,
    staleTime: 60000,
  });

  const tenant = central ? null : tenantQuery.data || null;

  useEffect(() => {
    if (central) {
      resetBrandingColor();
      setSystemTimezone(TIMEZONE);
      return;
    }

    if (tenant) {
      document.title = `${tenant.name} · MediTurno`;
      applyBrandingColor(tenant.branding?.primary_color);
      setSystemTimezone(tenant.timezone || TIMEZONE);
    }

    return () => {
      resetBrandingColor();
    };
  }, [central, tenant]);

  const switchTenant = useCallback(
    (newSlug) => {
      const normalized = normalizeTenantSlug(newSlug);
      if (!normalized || normalized === slug) return;
      queryClient.clear();
      setActiveTenantSlug(normalized);
      setSlug(normalized);
    },
    [queryClient, slug],
  );

  const value = {
    tenant,
    slug,
    isLoading: !central && tenantQuery.isPending,
    isLocked: isSubdomainLocked(),
    switchTenant,
  };

  if (central) {
    return <TenantContext.Provider value={value}>{children}</TenantContext.Provider>;
  }

  if (tenantQuery.isPending) {
    return (
      <TenantContext.Provider value={value}>
        <Spinner label="Cargando información de la clínica…" />
      </TenantContext.Provider>
    );
  }

  if (tenantQuery.isError) {
    const status = tenantQuery.error?.response?.status;
    const code = tenantQuery.error?.response?.data?.code;

    if (status === 404 || code === 'TENANT_NOT_FOUND') {
      return (
        <TenantContext.Provider value={value}>
          <TenantNotFoundPage slug={slug} onSwitch={switchTenant} />
        </TenantContext.Provider>
      );
    }

    if (status === 403 && code === 'TENANT_SUSPENDED') {
      return (
        <TenantContext.Provider value={value}>
          <TenantSuspendedPage slug={slug} onSwitch={switchTenant} />
        </TenantContext.Provider>
      );
    }

    return (
      <TenantContext.Provider value={value}>
        <main className="status-page">
          <span className="icon-tile orange">
            <AlertTriangle size={28} />
          </span>
          <h1>No pudimos cargar la clínica</h1>
          <ErrorMessage error={tenantQuery.error} onRetry={() => tenantQuery.refetch()} />
          <TenantRecoveryControl currentSlug={slug} onSwitch={switchTenant} />
        </main>
      </TenantContext.Provider>
    );
  }

  return <TenantContext.Provider value={value}>{children}</TenantContext.Provider>;
}

export const useTenant = () => useContext(TenantContext);
