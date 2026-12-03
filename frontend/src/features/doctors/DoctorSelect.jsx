import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import { catalogApi } from '@/api/catalog';
import { Input, Select, Pagination, ErrorMessage } from '@/components/ui';
import { useDebounce } from '@/lib/hooks';

export default function DoctorSelect({ value, onChange, includeInactive = false }) {
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const term = useDebounce(search);
  const query = useQuery({
    queryKey: ['doctors', 'selector', term, page, includeInactive],
    queryFn: () =>
      catalogApi.doctors({
        search: term || undefined,
        page,
        include_inactive: includeInactive ? 1 : undefined,
      }),
  });
  const selected = useQuery({
    queryKey: ['doctors', String(value)],
    queryFn: () => catalogApi.doctor(value),
    enabled: !!value,
  });
  const rows = query.data?.data || [];
  return (
    <div className="doctor-select">
      <div className="form-grid">
        <Input
          label="Buscar profesional"
          value={search}
          placeholder="Nombre del médico"
          onChange={(event) => {
            setSearch(event.target.value);
            setPage(1);
          }}
        />
        <Select label="Médico" value={value} onChange={(event) => onChange(event.target.value)}>
          <option value="">Selecciona un médico</option>
          {selected.data && !rows.some((item) => String(item.id) === String(value)) && (
            <option value={value}>{selected.data.name}</option>
          )}
          {rows.map((item) => (
            <option key={item.id} value={item.id}>
              {item.name}
              {!item.is_active ? ' (inactivo)' : ''}
            </option>
          ))}
        </Select>
      </div>
      <ErrorMessage error={query.error} onRetry={() => query.refetch()} />
      <Pagination meta={query.data?.meta} onChange={setPage} />
    </div>
  );
}
