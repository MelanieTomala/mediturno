# Change: add-multitenancy

## Why

El MVP inicial de MediTurno operaba como una instancia única (single-tenant). Para escalar el producto a múltiples clínicas o centros médicos sin fragmentar la experiencia del paciente en portales y cuentas separadas, se adopta un modelo de **Marketplace Multi-Tenant Unificado**: una sola plataforma, un único login y catálogo unificado hacia el paciente, con aislamiento estricto de datos, agendas, métricas y configuración hacia adentro para cada clínica.

## What Changes

- **ADDED** capacidad `tenancy`: entidad `Tenant` (clínica), aislamiento en doble capa (`BelongsToTenant` fail-closed + PostgreSQL RLS) para los recursos de clínica (`doctors`, `specialties`, `schedules`, `blocked_slots`, `appointments`), resolución automática del tenant a partir del usuario autenticado (`admin`/`doctor`) o deducida del recurso elegido (`doctor`/`appointment`) para pacientes, y catálogo público `GET /api/v1/tenants` con filtro opcional por clínica.
- **ADDED** capacidad `central-admin`: rol `super_admin` (global, `tenant_id IS NULL`) y endpoints `/api/v1/central/*` para aprovisionar clínicas (transacción `tenant` + primer `admin`), actualizar reglas/branding, suspender/reactivar y consultar métricas agregadas de plataforma.
- **MODIFIED** capacidad `auth`: **login único** (`POST /api/v1/auth/login`) para los 4 roles (`patient`, `doctor`, `admin`, `super_admin`) con `email` único global; pacientes globales (`users.tenant_id IS NULL`, `patients.tenant_id IS NULL`); detección automática del tenant del `admin`/`doctor` desde su cuenta (con rechazo `403 TENANT_SUSPENDED` si su clínica está suspendida y `403 TENANT_MISMATCH` si intenta operar con header de otra clínica).
- **MODIFIED** capacidades `specialties`, `doctors`, `schedules`, `appointments`, `admin-dashboard` y `notifications`: catálogo público unificado mostrando solo clínicas activas (con filtro opcional por clínica), deducción automática de `tenant_id` al consultar disponibilidad/reservar/cancelar/reprogramar, historial y notificaciones consolidados para el paciente, y aislamiento estricto por clínica para `doctor` y `admin`.
- **MODIFIED** frontend React: login único con redirección automática por rol (`patient` → `/patient`, `doctor` → `/doctor`, `admin` → `/admin`, `super_admin` → `/central`), un solo token de sesión, catálogo marketplace con badge/filtro opcional de clínica, historial consolidado para pacientes, branding automático de clínica para `admin`/`doctor` y panel de `super_admin` (`/central`).

## Impact

- **Specs nuevas:** `tenancy`, `central-admin`.
- **Specs modificadas:** `auth`, `appointments`.
- **Base de datos:** tabla `tenants`, `tenant_id` en tablas de negocio (`doctors`, `specialties`, `doctor_specialty`, `schedules`, `blocked_slots`, `appointments`), `users.tenant_id` nullable para `super_admin` y `patient` (obligatorio para `admin` y `doctor`), `patients` y `notifications` globales/consolidables, índices únicos compuestos y políticas RLS en PostgreSQL.
- **Backend:** módulo `app/Modules/Tenancy`, middlewares `ResolveOptionalTenant` y `ResolveAuthenticatedTenant`, trait `BelongsToTenant`, `TenantSettingsResolver` y suite PHPUnit de aislamiento y flujo marketplace.
- **Frontend:** login unificado, catálogo marketplace con filtro opcional de clínica, historial consolidado y panel central `/central`.

## Execution Order

Las tareas están divididas por capa y ordenadas cronológicamente:

1. [`tasks-backend.md`](./tasks-backend.md) — fases MB0–MB7.
2. [`tasks-frontend.md`](./tasks-frontend.md) — fases MF0–MF5.
3. [`tasks.md`](./tasks.md) — índice, línea de tiempo combinada y Definition of Done.
