import { describe, expect, it } from 'vitest';
import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { renderApp } from './render';
import { getTokenKey } from '@/lib/tenant';

describe('Multi-tenant resolution, branding and state screens', () => {
  it('applies dynamic branding and clears cache and session when switching clinics', async () => {
    const user = userEvent.setup();
    renderApp('/specialties', { authenticated: true, tenant: 'clinica-norte' });

    expect(await screen.findByText('Cardiología')).toBeInTheDocument();
    expect(screen.getAllByText('Clínica MediTurno Norte').length).toBeGreaterThan(0);
    expect(document.documentElement.style.getPropertyValue('--primary')).toBe('#696cff');
    expect(screen.getByRole('link', { name: 'Mi panel' })).toBeInTheDocument();

    const switcher = screen.getByLabelText('Cambiar clínica');
    await user.selectOptions(switcher, 'clinica-sur');

    expect(await screen.findByText('Pediatría')).toBeInTheDocument();
    expect(screen.queryByText('Cardiología')).not.toBeInTheDocument();
    expect(screen.getAllByText('Clínica MediTurno Sur').length).toBeGreaterThan(0);
    await waitFor(() => {
      expect(document.documentElement.style.getPropertyValue('--primary')).toBe('#0f766e');
    });
    expect(localStorage.getItem(getTokenKey('clinica-sur'))).toBeNull();
    expect(screen.getByRole('link', { name: 'Iniciar sesión' })).toBeInTheDocument();
  });

  it('renders TenantSuspendedPage on 403 TENANT_SUSPENDED and allows recovering to an active clinic', async () => {
    const user = userEvent.setup();
    renderApp('/', { tenant: 'clinica-suspendida' });

    expect(
      await screen.findByRole('heading', {
        name: /La clínica «clinica-suspendida» está suspendida temporalmente/i,
      }),
    ).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Cambiar de clínica' }));
    expect(await screen.findAllByText('Clínica MediTurno Norte')).not.toHaveLength(0);
  });

  it('renders TenantNotFoundPage on 404 TENANT_NOT_FOUND', async () => {
    renderApp('/', { tenant: 'clinica-inexistente' });

    expect(
      await screen.findByRole('heading', {
        name: /No encontramos la clínica «clinica-inexistente»/i,
      }),
    ).toBeInTheDocument();
  });
});
