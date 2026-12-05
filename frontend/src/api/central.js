import { api, get, getResource, resource } from './client';

export const centralApi = {
  login: async (values) => (await api.post('/central/auth/login', values)).data,
  logout: () => api.post('/central/auth/logout'),
  metrics: async () => (await api.get('/central/metrics')).data,
  tenants: (params) => get('/central/tenants', params),
  tenant: (id) => getResource(`/central/tenants/${id}`),
  createTenant: async (values) => resource(await api.post('/central/tenants', values)),
  updateTenant: async (id, values) => resource(await api.put(`/central/tenants/${id}`, values)),
  suspendTenant: async (id) => resource(await api.patch(`/central/tenants/${id}/suspend`)),
  activateTenant: async (id) => resource(await api.patch(`/central/tenants/${id}/activate`)),
};
