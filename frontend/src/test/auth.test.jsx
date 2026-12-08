import { describe, expect, it } from 'vitest';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { http, HttpResponse } from 'msw';
import { renderApp } from './render';
import { server, base } from './server';
import { makeUser } from './fixtures';
import { TOKEN_KEY } from '@/api/client';

describe('Authentication and role access', () => {
  it.each([
    ['patient', 'Hola, Ana'],
    ['doctor', 'Mi agenda'],
    ['admin', 'Vista general'],
    ['super_admin', 'Resumen global'],
  ])('logs in via unified /login and opens the %s panel', async (role, heading) => {
    let body;
    let tenantHeader = 'unset';
    server.use(
      http.post(`${base}/auth/login`, async ({ request }) => {
        body = await request.json();
        tenantHeader = request.headers.get('x-tenant-slug');
        return HttpResponse.json({ token: 'new-token', user: makeUser(role) });
      }),
    );
    const user = userEvent.setup();
    renderApp('/login');
    await user.type(await screen.findByLabelText('Correo electrónico'), 'ana@example.com');
    await user.type(screen.getByLabelText('Contraseña'), 'password');
    await user.click(screen.getByRole('button', { name: 'Iniciar sesión' }));
    expect(await screen.findByRole('heading', { level: 1, name: heading })).toBeInTheDocument();
    expect(body).toEqual({ email: 'ana@example.com', password: 'password' });
    expect(tenantHeader).toBeNull();
    expect(localStorage.getItem(TOKEN_KEY)).toBe('new-token');
  });

  it('maps server validation to the email field', async () => {
    server.use(
      http.post(`${base}/auth/login`, () =>
        HttpResponse.json(
          { message: 'Revisa tus datos.', errors: { email: ['El correo no está registrado.'] } },
          { status: 422 },
        ),
      ),
    );
    const user = userEvent.setup();
    renderApp('/login');
    await user.type(await screen.findByLabelText('Correo electrónico'), 'ana@example.com');
    await user.type(screen.getByLabelText('Contraseña'), 'password');
    await user.click(screen.getByRole('button', { name: 'Iniciar sesión' }));
    expect(await screen.findByText('El correo no está registrado.')).toBeInTheDocument();
    expect(screen.getByLabelText('Correo electrónico')).toHaveAttribute('aria-invalid', 'true');
  });

  it('validates registration confirmation before sending', async () => {
    const user = userEvent.setup();
    renderApp('/register');
    await user.type(await screen.findByLabelText('Nombre completo'), 'Ana Torres');
    await user.type(screen.getByLabelText('Correo electrónico'), 'ana@example.com');
    await user.type(screen.getByLabelText('Documento de identidad'), '0912345678');
    await user.type(screen.getByLabelText('Contraseña'), 'password');
    await user.type(screen.getByLabelText('Confirmar contraseña'), 'different');
    await user.click(screen.getByRole('button', { name: 'Crear mi cuenta' }));
    expect(await screen.findByText('Las contraseñas no coinciden.')).toBeInTheDocument();
  });

  it('redirects an anonymous patient request to login', async () => {
    renderApp('/patient/book');
    expect(
      await screen.findByRole('heading', { name: 'Qué gusto verte de nuevo' }),
    ).toBeInTheDocument();
  });

  it('rejects access to a different role panel', async () => {
    renderApp('/admin/users', { authenticated: true });
    expect(
      await screen.findByRole('heading', { name: 'Este espacio pertenece a otro rol' }),
    ).toBeInTheDocument();
  });

  it('clears an expired session and redirects to login', async () => {
    server.use(
      http.get(`${base}/me`, () =>
        HttpResponse.json({ message: 'Unauthenticated' }, { status: 401 }),
      ),
    );
    renderApp('/patient', { authenticated: true });
    expect(
      await screen.findByRole('heading', { name: 'Qué gusto verte de nuevo' }),
    ).toBeInTheDocument();
    expect(localStorage.getItem(TOKEN_KEY)).toBeNull();
  });
});
