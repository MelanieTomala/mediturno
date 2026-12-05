import { getResource } from './client';

export const tenantApi = {
  current: () => getResource('/tenant'),
};
