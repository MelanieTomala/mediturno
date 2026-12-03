import { api, get, getResource, resource } from './client';
export const catalogApi = {
  specialties: (params) => get('/specialties', params),
  doctors: (params) => get('/doctors', params),
  doctor: (id) => getResource(`/doctors/${id}`),
  saveSpecialty: async (id, values) =>
    resource(await (id ? api.put(`/specialties/${id}`, values) : api.post('/specialties', values))),
  toggleSpecialty: (item) =>
    api.patch(`/specialties/${item.id}/${item.is_active ? 'deactivate' : 'activate'}`),
  saveDoctor: async (id, values) =>
    resource(await (id ? api.put(`/doctors/${id}`, values) : api.post('/doctors', values))),
};
