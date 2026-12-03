import { useQuery } from '@tanstack/react-query';
import { appointmentsApi } from '@/api/appointments';
export const useAppointments = (filters) =>
  useQuery({ queryKey: ['appointments', filters], queryFn: () => appointmentsApi.list(filters) });
export const useAvailability = (doctorId, selectedDate) =>
  useQuery({
    queryKey: ['availability', String(doctorId), selectedDate],
    queryFn: () => appointmentsApi.availability(doctorId, selectedDate),
    enabled: !!doctorId && !!selectedDate,
    staleTime: 0,
  });
