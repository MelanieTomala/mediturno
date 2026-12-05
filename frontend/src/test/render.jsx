import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { ToastProvider } from '@/components/ui';
import { AuthProvider } from '@/features/auth/AuthProvider';
import { CENTRAL_TOKEN_KEY, CENTRAL_USER_KEY, TENANT_STORAGE_KEY, getTokenKey } from '@/lib/tenant';
import { superAdmin } from './fixtures';
import App from '@/app/App';

export function renderApp(
  path,
  { authenticated = false, tenant = 'clinica-norte', centralAuthenticated = false } = {},
) {
  localStorage.setItem(TENANT_STORAGE_KEY, tenant);
  if (authenticated) {
    localStorage.setItem(getTokenKey(tenant), 'test-token');
  }
  if (centralAuthenticated) {
    localStorage.setItem(CENTRAL_TOKEN_KEY, 'central-token');
    sessionStorage.setItem(CENTRAL_USER_KEY, JSON.stringify(superAdmin));
  }
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false, gcTime: 0 }, mutations: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <MemoryRouter initialEntries={[path]}>
        <ToastProvider>
          <AuthProvider>
            <App />
          </AuthProvider>
        </ToastProvider>
      </MemoryRouter>
    </QueryClientProvider>,
  );
}
