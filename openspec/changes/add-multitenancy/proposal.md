# Change: add-multitenancy

## Why

El MVP actual de MediTurno opera como una instancia única (single-tenant): todas las especialidades, médicos, pacientes, citas, métricas y configuraciones pertenecen a una sola clínica. Para escalar el producto a múltiples clínicas o consultorios independientes sin desplegar una instancia ni una base de datos separada por cada cliente, se requiere evolucionar el sistema hacia una arquitectura **multi-tenant** con aislamiento estricto de datos, configuración por clínica y administración centralizada.

## What Changes

- **ADDED** capacidad `tenancy`: entidad `Tenant` (clínica/organización), resolución por subdominio o header `X-Tenant-Slug`, contexto de tenant por request (`TenantContext`), aislamiento automático vía Eloquent Global Scope (`BelongsToTenant`) + PostgreSQL Row-Level Security (RLS) y reglas de negocio configurables por clínica (`settings` JSONB).
- **ADDED** capacidad `central-admin`: rol `super_admin` (sin `tenant_id`) y endpoints `/api/v1/central/tenants` para aprovisionar clínicas (transacción `tenant` + primer `admin`), actualizar configuración, suspender/reactivar y consultar métricas globales de plataforma.
- **MODIFIED** capacidad `auth`: unicidad de email por tenant (`(tenant_id, lower(email))`), validación cruzada de token (`EnsureTenantMatch` → `403 TENANT_MISMATCH`) y soporte de login central para `super_admin`.
- **MODIFIED** capacidades `specialties`, `doctors`, `schedules`, `appointments`, `admin-dashboard` y `notifications`: todas las tablas, índices únicos (incluido el índice único parcial de reservas confirmadas), consultas agregadas, seeders y reglas (`cancellation_min_hours`, `booking_max_days_ahead`, `allow_patient_overlap`, `timezone`) pasan a estar acotadas por `tenant_id`.
- **MODIFIED** frontend React: resolución de clínica activa (subdominio o selector en desarrollo), inyección del header `X-Tenant-Slug` en Axios, branding dinámico (`GET /api/v1/tenant`), aislamiento de tokens/caché por tenant y panel de `super_admin` (`/central/tenants`).

## Impact

- **Specs nuevas:** `tenancy`, `central-admin`.
- **Specs modificadas:** `auth`, `appointments` (y propagación de `tenant_id` a `specialties`, `doctors`, `schedules`, `admin-dashboard`, `notifications`).
- **Base de datos:** nueva tabla `tenants`, migración aditiva de `tenant_id` en 9 tablas existentes, reconstrucción de índices únicos compuestos, políticas RLS en PostgreSQL y migración de datos existentes a un tenant por defecto.
- **Backend:** nuevo módulo `app/Modules/Tenancy`, middlewares `ResolveTenant` y `EnsureTenantMatch`, trait `BelongsToTenant`, `TenantSettingsResolver` y suite PHPUnit dedicada de aislamiento multi-tenant.
- **Frontend:** `TenantProvider`, interceptor `X-Tenant-Slug`, branding dinámico y vistas de administración central.

## Execution Order

Las tareas están divididas por capa y ordenadas cronológicamente:

1. [`tasks-backend.md`](./tasks-backend.md) — fases MB0–MB7.
2. [`tasks-frontend.md`](./tasks-frontend.md) — fases MF0–MF5.
3. [`tasks.md`](./tasks.md) — índice, línea de tiempo combinada y Definition of Done.
