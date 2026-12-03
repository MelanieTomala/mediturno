import { api, get, getResource, resource } from './client';
export const appointmentsApi = {
  list: (params) => get('/appointments', params),
  detail: (id) => getResource(`/appointments/${id}`),
  availability: (doctorId, date) => get(`/doctors/${doctorId}/availability`, { date }),
  book: async (values) => resource(await api.post('/appointments', values)),
  cancel: (id, values) => api.patch(`/appointments/${id}/cancel`, values),
  reschedule: (id, values) => api.patch(`/appointments/${id}/reschedule`, values),
  status: (id, status) => api.patch(`/appointments/${id}/status`, { status }),
};
