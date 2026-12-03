import { api, get } from './client';
export const schedulesApi = {
  list: (id) => get(`/doctors/${id}/schedules`),
  save: (doctorId, id, values) =>
    id ? api.put(`/schedules/${id}`, values) : api.post(`/doctors/${doctorId}/schedules`, values),
  remove: (id) => api.delete(`/schedules/${id}`),
  blocks: (id, params) => get(`/doctors/${id}/blocked-slots`, params),
  block: (id, values) => api.post(`/doctors/${id}/blocked-slots`, values),
  removeBlock: (id) => api.delete(`/blocked-slots/${id}`),
};
