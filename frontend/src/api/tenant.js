import { get, getResource } from './client';

export const tenantApi = {
  list: () => get('/tenants'),
  current: () => getResource('/tenant'),
};
