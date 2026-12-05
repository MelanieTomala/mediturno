export const RESERVED_SUBDOMAINS = ['www', 'api', 'admin', 'central', 'localhost'];
export const TENANT_STORAGE_KEY = 'mediturno.tenant';
export const DEFAULT_TENANT = import.meta.env.VITE_DEFAULT_TENANT || 'clinica-norte';
export const CENTRAL_TOKEN_KEY = 'mediturno.token.central';
export const CENTRAL_USER_KEY = 'mediturno.user.central';
export const TENANT_CHANGED_EVENT = 'mediturno:tenant-changed';

const SLUG_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const IPV4_PATTERN = /^\d{1,3}(?:\.\d{1,3}){3}$/;

export function normalizeTenantSlug(slug) {
  return String(slug || '')
    .trim()
    .toLowerCase();
}

export function extractSubdomain(hostname) {
  const host = String(hostname || '')
    .trim()
    .toLowerCase()
    .replace(/:\d+$/, '');

  if (!host || host === 'localhost' || host.includes(':') || IPV4_PATTERN.test(host)) {
    return null;
  }

  const parts = host.split('.').filter(Boolean);
  let candidate = null;

  if (parts.length >= 2 && parts[parts.length - 1] === 'localhost') {
    candidate = parts[0];
  } else if (parts.length >= 3) {
    candidate = parts[0];
  }

  if (!candidate || RESERVED_SUBDOMAINS.includes(candidate) || !SLUG_PATTERN.test(candidate)) {
    return null;
  }

  return candidate;
}

export function isSubdomainLocked() {
  if (typeof window === 'undefined') return false;
  return Boolean(extractSubdomain(window.location.hostname));
}

export function getActiveTenantSlug() {
  if (typeof window === 'undefined') return DEFAULT_TENANT;
  const fromHost = extractSubdomain(window.location.hostname);
  if (fromHost) return fromHost;

  const fromStorage = normalizeTenantSlug(localStorage.getItem(TENANT_STORAGE_KEY));
  if (fromStorage && SLUG_PATTERN.test(fromStorage) && !RESERVED_SUBDOMAINS.includes(fromStorage)) {
    return fromStorage;
  }

  return normalizeTenantSlug(DEFAULT_TENANT) || 'clinica-norte';
}

export function setActiveTenantSlug(slug) {
  const normalized = normalizeTenantSlug(slug);
  if (!normalized || typeof window === 'undefined') return;
  localStorage.setItem(TENANT_STORAGE_KEY, normalized);
  window.dispatchEvent(new CustomEvent(TENANT_CHANGED_EVENT, { detail: { slug: normalized } }));
}

export function isCentralPath(pathname) {
  const path = pathname ?? (typeof window !== 'undefined' ? window.location.pathname : '');
  return path === '/central' || path.startsWith('/central/');
}

export function getTokenKey(slug = getActiveTenantSlug()) {
  const normalized = normalizeTenantSlug(slug) || DEFAULT_TENANT;
  return `mediturno.token.${normalized}`;
}
