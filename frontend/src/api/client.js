import axios from 'axios';

export const TOKEN_KEY = 'mediturno.token';
export const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8080/api/v1',
  timeout: 20000,
  headers: { Accept: 'application/json' },
});
api.interceptors.request.use((config) => {
  const token = localStorage.getItem(TOKEN_KEY);
  if (token) config.headers.Authorization = `Bearer ${token}`;
  return config;
});
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401 && !error.config?.url?.startsWith('/auth/')) {
      localStorage.removeItem(TOKEN_KEY);
      window.dispatchEvent(new Event('mediturno:unauthenticated'));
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
