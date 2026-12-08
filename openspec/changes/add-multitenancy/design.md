# Design: add-multitenancy (Marketplace Multi-Tenant Unificado)

## Context

MediTurno opera sobre Laravel 13 + PostgreSQL 16 + React 18. En lugar de un SaaS en silos (donde cada clínica exige su propia URL y el paciente debe crear una cuenta distinta por clínica), se implementa un **Marketplace Multi-Tenant Unificado**:

- **Hacia afuera (paciente):** una sola plataforma, un único login, catálogo unificado de todas las clínicas activas, reserva transparente (sin elegir tenant manualmente) e historial/notificaciones consolidados.
- **Hacia adentro (clínicas y plataforma):** aislamiento estricto de datos, agendas, citas, ocupación y usuarios entre clínicas, con suspensión inmediata que oculta toda la oferta de la clínica suspendida sin afectar a los pacientes ni al resto de clínicas.

## Goals / Non-Goals

**Goals**
- Login único (`POST /api/v1/auth/login`) e identidad global para `patient`, `doctor`, `admin` y `super_admin`.
- Aislamiento estricto en doble capa (Eloquent Global Scope fail-closed + PostgreSQL RLS) para recursos pertenecientes a cada clínica.
- Deducción automática de `tenant_id` desde el `doctor` o la `appointment` cuando el paciente consulta disponibilidad, reserva, cancela o reprograma.
- Reglas de negocio y branding propios por clínica (`timezone`, `cancellation_min_hours`, `booking_max_days_ahead`, `allow_patient_overlap`, `branding`).
- Cobertura PHPUnit y Vitest completa de aislamiento cross-tenant, suspensión de clínicas y flujo marketplace.

**Non-Goals**
- Base de datos física por tenant (database-per-tenant).
- Pasarelas de pago o facturación SaaS.
- Múltiples clínicas asignadas simultáneamente a un mismo `admin` o `doctor`.

## Decisions

### M1. Estrategia de almacenamiento: Shared Database + Shared Schema (`tenant_id`) + PostgreSQL RLS
- Los recursos de negocio de cada clínica (`doctors`, `specialties`, `doctor_specialty`, `schedules`, `blocked_slots`, `appointments`) llevan `tenant_id BIGINT NOT NULL REFERENCES tenants(id)` y políticas RLS en PostgreSQL.
- `patients` es global (`tenant_id IS NULL`): un paciente tiene una sola ficha y puede reservar en cualquier clínica activa.
- `notifications` almacena `tenant_id` nullable (estampado cuando proviene de una cita) y se consulta siempre filtrada por `user_id` para consolidar avisos del paciente entre clínicas.

### M2. Identidad unificada y coherencia de roles en `users`
- `users.email` es único global (`UNIQUE (lower(email))`) y `patients.document_number` es único global (`UNIQUE (document_number)`).
- CHECK constraint en PostgreSQL garantiza la relación rol ↔ tenant:
  `CHECK ((role IN ('super_admin', 'patient') AND tenant_id IS NULL) OR (role IN ('admin', 'doctor') AND tenant_id IS NOT NULL))`.
- `POST /api/v1/auth/login` autentica a los 4 roles sin requerir header ni subdominio. Si el usuario es `admin` o `doctor` de una clínica `suspended`, el login se rechaza con `403 TENANT_SUSPENDED`.

### M3. Resolución automática y transparente de Tenant
- **Rutas públicas del catálogo (`GET /specialties`, `GET /doctors`, `GET /tenants`):**
  - Middleware `ResolveOptionalTenant`: si llega `X-Tenant-Slug`, `?tenant_slug=` o subdominio opcional, filtra por ese tenant (404 si no existe, 403 si está suspendido); si no llega, el catálogo devuelve la oferta unificada de **todos los tenants con `status = 'active'`**.
- **Rutas autenticadas (`/api/v1/*`):**
  - Middleware `ResolveAuthenticatedTenant` (tras `auth:sanctum`):
    - Para `admin` y `doctor`: resuelve automáticamente `$user->tenant` (cacheado como array plano en `Cache::remember`, sin serializar modelos Eloquent), verifica que esté `active` (`403 TENANT_SUSPENDED`), verifica que si se envió `X-Tenant-Slug` coincida (`403 TENANT_MISMATCH`), y fija `TenantContext` + `app.current_tenant_id` en PostgreSQL.
    - Para `patient`: mantiene `TenantContext` libre para listados consolidados (`GET /appointments`, `GET /notifications`), y cada operación puntual (`GET /doctors/{id}/availability`, `POST /appointments`, `PATCH /appointments/{id}/cancel|reschedule`) **deduce `$tenant` del `doctor` o la `appointment`** y ejecuta la lógica dentro de `TenantContext::runFor($tenant, ...)`.
    - Para `super_admin`: opera sin tenant sobre `/api/v1/central/*`.

### M4. Aislamiento Fail-Closed (`BelongsToTenant`)
- `Doctor`, `Specialty`, `Schedule`, `BlockedSlot` y `Appointment` mantienen `BelongsToTenant` + `TenantScope` fail-closed: cualquier consulta sin `TenantContext` activo lanza `MissingTenantContextException`, obligando a que los flujos marketplace/paciente declaren explícitamente `withoutTenantScope()` combinado con filtros de seguridad (`whereHas('tenant', active)` o `where('patient_id', $patient->id)`).
- Cuando un `admin` o `doctor` solicita un recurso de otra clínica por ID, `TenantScope` impide encontrarlo y Laravel responde `404`.

### M5. Concurrencia y reglas por clínica (`TenantSettingsResolver`)
- El índice único parcial `appointments_tenant_doctor_slot_unique ON appointments (tenant_id, doctor_id, starts_at) WHERE status = 'confirmed'` garantiza atomicidad por clínica y médico.
- Al reservar, `AppointmentService::book()` valida que el tenant del médico esté `active` (`403 TENANT_SUSPENDED` si está suspendido), ejecuta la transacción dentro de `TenantContext::runFor($doctor->tenant, ...)` aplicando las reglas propias de esa clínica (`cancellation_min_hours`, `booking_max_days_ahead`, `allow_patient_overlap`, `timezone`), y verifica solapamiento del paciente **de forma global** (`Appointment::withoutTenantScope()`) para impedir que un paciente reserve dos citas simultáneas en clínicas distintas.

### M6. Frontend unificado
- **Un solo login (`/login`)** y **un solo token (`mediturno.token`)** para todos los roles.
- Redirección automática tras login según `user.role`: `patient` → `/patient`, `doctor` → `/doctor`, `admin` → `/admin`, `super_admin` → `/central`.
- Catálogo público muestra badge con el nombre de la clínica en cada médico/especialidad y ofrece un filtro opcional por clínica (`GET /api/v1/tenants`).
- En el portal de `admin` y `doctor`, el header y la zona horaria se hidratan automáticamente desde `user.tenant` (sin selector manual de clínica).
- El `super_admin` accede directo a `/central` y `/central/tenants` desde el mismo login.

## Data Model (Marketplace Multi-Tenant)

```mermaid
erDiagram
    tenants ||--o{ users : "has staff (admin/doctor)"
    tenants ||--o{ doctors : owns
    tenants ||--o{ specialties : owns
    tenants ||--o{ schedules : owns
    tenants ||--o{ blocked_slots : owns
    tenants ||--o{ appointments : hosts
    users ||--o| patients : "global patient (tenant_id NULL)"
    patients ||--o{ appointments : "books across clinics"
    users ||--o{ notifications : "consolidated by user_id"
```
