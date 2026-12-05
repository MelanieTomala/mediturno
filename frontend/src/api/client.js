import axios from 'axios';
import {
  CENTRAL_TOKEN_KEY,
  CENTRAL_USER_KEY,
  getActiveTenantSlug,
  getTokenKey,
} from '@/lib/tenant';

export const TOKEN_KEY = 'mediturno.token';

export function isCentralApiUrl(url = '') {
  return url === '/central' || url.startsWith('/central/') || url.startsWith('central/');
}

export function getActiveTokenKey(url = '') {
  if (isCentralApiUrl(url)) return CENTRAL_TOKEN_KEY;
  return getTokenKey(getActiveTenantSlug());
}

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8080/api/v1',
  timeout: 20000,
  headers: { Accept: 'application/json' },
});

api.interceptors.request.use((config) => {
  const url = config.url || '';
  const central = isCentralApiUrl(url);

  if (central) {
    if (config.headers) {
      delete config.headers['X-Tenant-Slug'];
    }
    const token = localStorage.getItem(CENTRAL_TOKEN_KEY);
    if (token) config.headers.Authorization = `Bearer ${token}`;
  } else {
    const slug = getActiveTenantSlug();
    config.headers['X-Tenant-Slug'] = slug;
    const token = localStorage.getItem(getTokenKey(slug));
    if (token) config.headers.Authorization = `Bearer ${token}`;
  }

  return config;
});

api.interceptors.response.use(
  (response) => response,
  (error) => {
    const url = error.config?.url || '';
    if (
      error.response?.status === 401 &&
      !url.startsWith('/auth/') &&
      !url.startsWith('/central/auth/')
    ) {
      const central = isCentralApiUrl(url);
      if (central) {
        localStorage.removeItem(CENTRAL_TOKEN_KEY);
        sessionStorage.removeItem(CENTRAL_USER_KEY);
      } else {
        localStorage.removeItem(getTokenKey(getActiveTenantSlug()));
      }
      window.dispatchEvent(
        new CustomEvent('mediturno:unauthenticated', {
          detail: { scope: central ? 'central' : 'tenant' },
        }),
      );
    }
    return Promise.reject(error);
  },
);

export const resource = (response) => response.data.data ?? response.data;
export const get = async (path, params) => {
  const payload = (await api.get(path, { params })).data;
  return Array.isArray(payload) ? { data: payload } : payload;
};
export const getResource = async (path) => resource(await api.get(path));
