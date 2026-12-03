import { api, get } from './client';
export const notificationsApi = {
  list: (params) => get('/notifications', params),
  read: (id) => api.patch(`/notifications/${id}/read`),
  readAll: () => api.patch('/notifications/read-all'),
};
