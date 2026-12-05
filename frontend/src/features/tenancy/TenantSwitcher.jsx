import { useState } from 'react';
import { Building2 } from 'lucide-react';
import { useTenant } from './TenantProvider';
import { normalizeTenantSlug } from '@/lib/tenant';

const PRESET_TENANTS = [
  { slug: 'clinica-norte', label: 'Clínica Norte' },
  { slug: 'clinica-sur', label: 'Clínica Sur' },
];

export function TenantSwitcher({ compact = false }) {
  const { slug, switchTenant, isLocked } = useTenant();
  const [customMode, setCustomMode] = useState(false);
  const [customSlug, setCustomSlug] = useState('');

  if (isLocked) return null;

  const presets = PRESET_TENANTS.some((item) => item.slug === slug)
    ? PRESET_TENANTS
    : [...PRESET_TENANTS, { slug, label: slug }];

  const handleSelect = (event) => {
    const next = event.target.value;
    if (next === '__custom__') {
      setCustomMode(true);
      setCustomSlug('');
      return;
    }
    setCustomMode(false);
    switchTenant(next);
  };

  const handleCustomSubmit = (event) => {
    event.preventDefault();
    const normalized = normalizeTenantSlug(customSlug);
    if (!normalized) return;
    switchTenant(normalized);
    setCustomMode(false);
    setCustomSlug('');
  };

  if (customMode) {
    return (
      <form className={`tenant-switcher ${compact ? 'compact' : ''}`} onSubmit={handleCustomSubmit}>
        <Building2 size={15} aria-hidden="true" />
        <input
          type="text"
          aria-label="Ingresar identificador de clínica"
          placeholder="slug-clinica"
          value={customSlug}
          onChange={(event) => setCustomSlug(event.target.value)}
          autoFocus
        />
        <button type="submit" className="text-button">
          Ir
        </button>
        <button type="button" className="text-button" onClick={() => setCustomMode(false)}>
          Cancelar
        </button>
      </form>
    );
  }

  return (
    <div className={`tenant-switcher ${compact ? 'compact' : ''}`}>
      <Building2 size={15} aria-hidden="true" />
      <select aria-label="Cambiar clínica" value={slug} onChange={handleSelect}>
        {presets.map((item) => (
          <option key={item.slug} value={item.slug}>
            {item.label}
          </option>
        ))}
        <option value="__custom__">Otra clínica…</option>
      </select>
    </div>
  );
}
