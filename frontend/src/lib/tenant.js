import { TIMEZONE, setSystemTimezone } from '@/lib/dates';

export const RESERVED_SUBDOMAINS = ['www', 'api', 'admin', 'central', 'localhost'];
export const DEFAULT_PRIMARY = '#696cff';

const SLUG_PATTERN = /^[a-z0-9]+(?:-[a-z0-9]+)*$/;
const IPV4_PATTERN = /^\d{1,3}(?:\.\d{1,3}){3}$/;
const HEX_COLOR_PATTERN = /^#[0-9a-fA-F]{6}$/;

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
  if (parts.length < 3 || parts[parts.length - 1] === 'localhost') {
    return null;
  }

  const candidate = parts[0];
  if (!candidate || RESERVED_SUBDOMAINS.includes(candidate) || !SLUG_PATTERN.test(candidate)) {
    return null;
  }

  return candidate;
}

export function getSubdomainTenantSlug() {
  if (typeof window === 'undefined') return null;
  return extractSubdomain(window.location.hostname);
}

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

export function applyBrandingColor(primaryColor) {
  if (typeof document === 'undefined') return;
  const root = document.documentElement;
  const color = HEX_COLOR_PATTERN.test(primaryColor || '') ? primaryColor : DEFAULT_PRIMARY;
  root.style.setProperty('--primary', color);
  root.style.setProperty('--primary-dark', adjustHexColor(color, -24));
  root.style.setProperty('--primary-soft', mixWithWhite(color, 0.88));
}

export function applyClinicBranding(tenant) {
  if (!tenant) {
    resetClinicBranding();
    return;
  }
  if (typeof document !== 'undefined') {
    document.title = tenant.name ? `${tenant.name} · MediTurno` : 'MediTurno';
  }
  applyBrandingColor(tenant.branding?.primary_color);
  setSystemTimezone(tenant.timezone || TIMEZONE);
}

export function resetClinicBranding() {
  if (typeof document !== 'undefined') {
    document.title = 'MediTurno';
  }
  applyBrandingColor(DEFAULT_PRIMARY);
  setSystemTimezone(TIMEZONE);
}
