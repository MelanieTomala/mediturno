import { api, getResource, resource } from './client';
export const authApi = {
  login: async (values) => (await api.post('/auth/login', values)).data,
  register: async (values) => (await api.post('/auth/register', values)).data,
  me: () => getResource('/me'),
  update: async (values) => resource(await api.put('/me', values)),
  logout: () => api.post('/auth/logout'),
};
