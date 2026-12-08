import axios from 'axios';
import { getSubdomainTenantSlug } from '@/lib/tenant';

export const TOKEN_KEY = 'mediturno.token';

export function isCentralApiUrl(url = '') {
  return url === '/central' || url.startsWith('/central/') || url.startsWith('central/');
}

export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8080/api/v1',
  timeout: 20000,
  headers: { Accept: 'application/json' },
});

api.interceptors.request.use((config) => {
  const url = config.url || '';
  const token = localStorage.getItem(TOKEN_KEY);
  if (token) {
    config.headers.Authorization = `Bearer ${token}`;
  }

  if (isCentralApiUrl(url)) {
    if (config.headers) {
      delete config.headers['X-Tenant-Slug'];
    }
  } else {
    const subdomainSlug = getSubdomainTenantSlug();
    if (subdomainSlug) {
      config.headers['X-Tenant-Slug'] = subdomainSlug;
    }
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
      localStorage.removeItem(TOKEN_KEY);
      window.dispatchEvent(new CustomEvent('mediturno:unauthenticated'));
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
