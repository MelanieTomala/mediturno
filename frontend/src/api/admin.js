import { api, get } from './client';
export const adminApi = {
  dashboard: (params) => get('/admin/dashboard', params),
  occupancy: (params) => get('/admin/occupancy', params),
  users: (params) => get('/admin/users', params),
  saveUser: (id, values) =>
    id ? api.put(`/admin/users/${id}`, values) : api.post('/admin/users', values),
  toggleUser: (id) => api.patch(`/admin/users/${id}/toggle-active`),
};
