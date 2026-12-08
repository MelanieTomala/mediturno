# Tasks — Frontend Multi-Tenant (React + Vite)

> Orden cronológico. Cada fase depende de las anteriores y del endpoint backend indicado (→ MB#).
> Convención: mantener el patrón contenedor-presentacional, ESLint y Vitest en verde.

## MF0. Resolución de clínica y cliente HTTP (→ MB2)
- [x] MF0.1 Crear utilidad `src/lib/tenant.js` para resolver el `slug` activo desde subdominio (`clinica-norte.localhost`) o `localStorage` (`mediturno.tenant`) con fallback a `VITE_DEFAULT_TENANT`
- [x] MF0.2 Actualizar `src/api/client.js` para inyectar automáticamente `X-Tenant-Slug` en rutas tenant-scoped (y omitirlo en `/central/*`)
- [x] MF0.3 Aislar `TOKEN_KEY` por tenant (`mediturno.token.<slug>` y `mediturno.token.central`) y manejar errores `400 TENANT_REQUIRED`, `403 TENANT_SUSPENDED` y `403 TENANT_MISMATCH` en `src/lib/errors.js`
- [x] MF0.4 Crear `src/api/tenant.js` (`GET /tenant`) y `src/api/central.js` (`/central/auth/login`, `/central/tenants`, `/central/metrics`)

## MF1. `TenantProvider` y branding dinámico (→ MB2.7)
- [x] MF1.1 Implementar `TenantProvider` (`src/features/tenancy/TenantProvider.jsx`) que consulta `GET /api/v1/tenant`, expone `tenant`, `slug`, `switchTenant(slug)` y limpia `QueryClient` al cambiar de clínica
- [x] MF1.2 Aplicar branding dinámico (nombre de clínica en header/título, `primary_color` en variable CSS `--primary` y `logo_url` si existe)
- [x] MF1.3 Actualizar `src/lib/dates.js` para usar `tenant.timezone` (fallback `America/Guayaquil`)
- [x] MF1.4 Crear pantallas de estado: `TenantNotFoundPage`, `TenantSuspendedPage` y selector rápido de clínica (`TenantSwitcher`) para entorno de desarrollo/demo

## MF2. Autenticación y rutas centrales (→ MB3)
- [x] MF2.1 Adaptar `AuthProvider` para soportar contexto `tenant` y contexto `central` (`super_admin`)
- [x] MF2.2 Agregar página `CentralLoginPage` (`/central/login`) y `ProtectedRoute` con soporte para `role="super_admin"`

## MF3. Panel de Super-Admin (`/central/*`) (→ MB4)
- [x] MF3.1 Crear layout `CentralLayout` con navegación propia (Resumen global, Clínicas)
- [x] MF3.2 Crear página `CentralDashboardPage` (`/central`) con métricas agregadas de plataforma
- [x] MF3.3 Crear página `CentralTenantsPage` (`/central/tenants`): listado paginado, filtros, modal de alta de clínica + admin inicial, edición de `settings`/branding y botones suspender/activar

## MF4. Pruebas automatizadas frontend (Vitest + RTL + MSW)
- [x] MF4.1 Actualizar `src/test/server.js` y `src/test/fixtures.js` para validar header `X-Tenant-Slug` y simular dos clínicas independientes
- [x] MF4.2 Agregar tests de `TenantProvider`: branding dinámico, cambio de clínica limpiando caché/sesión, pantalla de clínica suspendida (`403 TENANT_SUSPENDED`)
- [x] MF4.3 Agregar tests de `CentralTenantsPage`: login de `super_admin`, creación de clínica y suspensión

## MF5. Verificación y cierre
- [x] MF5.1 Pruebas E2E manuales contra la API real con 2 clínicas sembradas (`clinica-norte` y `clinica-sur`) + `super_admin`
- [x] MF5.2 Verificar `npm run lint`, `npm test` y `npm run build` sin warnings
- [x] MF5.3 Actualizar `frontend/README.md` con configuración multi-tenant (`VITE_DEFAULT_TENANT`, subdominios locales y acceso `/central/login`)

## MF6. Evolución a Marketplace Multi-Tenant Unificado (Login Único)
- [x] MF6.1 Unificar login (`/login`) y `TOKEN_KEY` único (`mediturno.token`) para los 4 roles con redirección automática (`patient` → `/patient`, `doctor` → `/doctor`, `admin` → `/admin`, `super_admin` → `/central`)
- [x] MF6.2 Eliminar `X-Tenant-Slug` obligatorio y `TenantSwitcher` manual; mostrar catálogo unificado con badge de clínica y filtro opcional vía `GET /api/v1/tenants`
- [x] MF6.3 Mostrar nombre de clínica en historial consolidado de citas del paciente y aplicar branding automático desde `user.tenant` para `admin` y `doctor`
- [x] MF6.4 Actualizar tests Vitest + MSW, verificar `npm test`, `npm run lint`, `npm run format:check` y `npm run build` en verde
