# Tasks — Backend Multi-Tenant (Laravel + PostgreSQL)

> Orden cronológico. Cada fase depende de las anteriores. Specs de referencia en `./specs/`.
> Convención: mantener PHPUnit en verde en cada fase y verificar aislamiento estricto entre tenants.

## MB0. Diseño y contrato
- [x] MB0.1 Validar decisiones M1–M8 de `design.md` (estrategia `tenant_id` + RLS, subdominio + `X-Tenant-Slug`, `super_admin`)
- [x] MB0.2 Actualizar `docs/database.md` con tabla `tenants`, columnas `tenant_id`, índices únicos compuestos y políticas RLS
- [x] MB0.3 Actualizar `docs/api.md` con header `X-Tenant-Slug`, `GET /api/v1/tenant` y rutas `/api/v1/central/*`

## MB1. Persistencia: tabla `tenants` y migración de `tenant_id`
- [x] MB1.1 Crear migración `tenants` (`id`, `name`, `slug` único lowercase, `status` con CHECK `active|suspended`, `timezone`, `settings` JSONB, `timestamps`)
- [x] MB1.2 Crear modelo `Tenant`, `TenantStatus` enum y `TenantFactory`
- [x] MB1.3 Crear migración aditiva de `tenant_id` en `users`, `patients`, `doctors`, `specialties`, `doctor_specialty`, `schedules`, `blocked_slots`, `appointments` y `notifications`
- [x] MB1.4 Implementar backfill idempotente en migración: crear tenant `default` y asignar `tenant_id` a filas existentes
- [x] MB1.5 Aplicar `NOT NULL`, FKs a `tenants(id)`, CHECK de `users` (`super_admin` ↔ `tenant_id IS NULL`), índices líderes por `tenant_id` y reconstruir índices únicos compuestos (incluido `appointments_tenant_doctor_slot_unique WHERE status = 'confirmed'`)
- [x] MB1.6 Agregar migración opcional/recomendada de PostgreSQL Row-Level Security (RLS) con política `current_setting('app.current_tenant_id', true)::bigint`

## MB2. Núcleo de Tenancy (`app/Modules/Tenancy`)
- [x] MB2.1 Crear `TenantContext` (singleton en contenedor con `set()`, `get()`, `id()`, `clear()`, `runFor(Tenant, Closure)`) y excepción `MissingTenantContextException`
- [x] MB2.2 Crear `TenantScope` (Eloquent Global Scope fail-closed) y trait `BelongsToTenant` (auto-asigna `tenant_id` en `creating` y bloquea mutaciones cross-tenant)
- [x] MB2.3 Aplicar `BelongsToTenant` a `Patient`, `Doctor`, `Specialty`, `Schedule`, `BlockedSlot`, `Appointment`, `Notification` y scope condicional en `User`
- [x] MB2.4 Crear `TenantSettingsResolver` para resolver `timezone`, `cancellation_min_hours`, `booking_max_days_ahead`, `allow_patient_overlap`, `slot_minutes` y `branding` desde el tenant activo con fallback a `config('mediturno.*')`
- [x] MB2.5 Crear middleware `ResolveTenant` (resuelve por `X-Tenant-Slug` o subdominio, valida `400 TENANT_REQUIRED` / `404 TENANT_NOT_FOUND` / `403 TENANT_SUSPENDED`, limpia contexto en `terminate()`)
- [x] MB2.6 Crear middleware `EnsureTenantMatch` (`$user->tenant_id === $tenantContext->id()`, si no `403 TENANT_MISMATCH`) y registrar ambos en `bootstrap/app.php`
- [x] MB2.7 Exponer endpoint público `GET /api/v1/tenant` (`TenantController` + `TenantPublicResource`)

## MB3. Adaptación de Auth y `super_admin`
- [x] MB3.1 Agregar caso `SuperAdmin = 'super_admin'` al enum `Role` y helper `User::isSuperAdmin()`
- [x] MB3.2 Actualizar `RegisterRequest`, `StoreAdminUserRequest`, `UpdateAdminUserRequest`, `StoreDoctorRequest` y `StoreSpecialtyRequest` para acotar reglas `unique` y `exists` al `tenant_id` activo
- [x] MB3.3 Implementar `POST /api/v1/central/auth/login` (solo `super_admin`, sin `ResolveTenant`) y `POST /api/v1/central/auth/logout`
- [x] MB3.4 Separar grupos de rutas en `routes/api.php`: `/api/v1/central/*` (`role:super_admin`) vs `/api/v1/*` (`tenant` + `auth:sanctum` + `tenant.match` + `role`)

## MB4. Administración Central de Tenants (`/api/v1/central/tenants`)
- [x] MB4.1 Crear `CentralTenantService` (`list`, `create` atómico con `admin` inicial, `update`, `suspend`, `activate`, `platformMetrics`)
- [x] MB4.2 Crear FormRequests (`StoreTenantRequest` con validación de slugs reservados, `UpdateTenantRequest` con validación de `settings` y `timezone`) y `TenantResource`
- [x] MB4.3 Crear `CentralTenantController` y registrar rutas `GET/POST/PUT /central/tenants`, `PATCH /central/tenants/{tenant}/suspend`, `PATCH /central/tenants/{tenant}/activate` y `GET /central/metrics`

## MB5. Adaptación de módulos de dominio y seeders
- [x] MB5.1 Migrar `AvailabilityService`, `AppointmentService`, `SlotGenerator`, `AppointmentResource`, `BlockedSlotService` y `AdminDashboardService` para leer reglas y zona horaria desde `TenantSettingsResolver`
- [x] MB5.2 Verificar que todas las validaciones `exists:` en `StoreAppointmentRequest`, `RescheduleAppointmentRequest`, `OccupancyRequest` y `StoreDoctorRequest` restrinjan explícitamente por `tenant_id`
- [x] MB5.3 Actualizar `NotificationService` para persistir notificaciones con el `tenant_id` de la cita
- [x] MB5.4 Actualizar factories y `DatabaseSeeder` para sembrar al menos 2 clínicas demo (`clinica-norte` y `clinica-sur`) + 1 `super_admin` (`superadmin@mediturno.test`)

## MB6. Suite PHPUnit de aislamiento, concurrencia y regresión
- [x] MB6.1 Actualizar tests existentes (81 tests) con helper de contexto de tenant en `tests/TestCase.php` (`withTenant()`)
- [x] MB6.2 Crear `TenantResolutionTest`: header, subdominio, `400 TENANT_REQUIRED`, `404 TENANT_NOT_FOUND`, `403 TENANT_SUSPENDED`, `GET /api/v1/tenant`
- [x] MB6.3 Crear `TenantIsolationTest`: intentos cross-tenant en catálogo, agendas, bloqueos, citas, notificaciones, dashboard y usuarios (`404`/`403 TENANT_MISMATCH`), más prueba fail-closed de `MissingTenantContextException`
- [x] MB6.4 Crear `CentralTenantsTest`: CRUD de tenants, creación atómica de admin inicial, suspensión inmediata, slugs reservados y bloqueo a roles no-`super_admin`
- [x] MB6.5 Crear `MultiTenantRulesAndConcurrencyTest`: reglas distintas por clínica (`cancellation_min_hours`, `timezone`), mismo email en dos clínicas y concurrencia simultánea independiente entre tenants
- [x] MB6.6 Verificar `QueryBudgetTest` sin regresiones N+1 tras añadir `tenant_id`

## MB7. Cierre backend
- [x] MB7.1 Correr `php artisan test` y `./vendor/bin/pint --test` en verde sin warnings
- [x] MB7.2 Actualizar `backend/README.md` y `docker-compose.yml` con variables multi-tenant y cuentas demo (`super_admin` + 2 clínicas)

## MB8. Evolución a Marketplace Multi-Tenant Unificado (Login Único)
- [x] MB8.1 Migración de esquema: `users` CHECK (`super_admin`/`patient` sin tenant, `admin`/`doctor` con tenant), `email` y `document_number` únicos globales, `patients.tenant_id` y `notifications.tenant_id` nullable
- [x] MB8.2 Login único (`POST /api/v1/auth/login`) para los 4 roles con detección automática de clínica (`403 TENANT_SUSPENDED` si la clínica está suspendida) y registro global de pacientes (`POST /api/v1/auth/register`)
- [x] MB8.3 Middlewares `ResolveOptionalTenant` (catálogo público unificado + filtro opcional por clínica + `GET /api/v1/tenants`) y `ResolveAuthenticatedTenant` (auto-resolución desde `user.tenant_id` para `admin`/`doctor`, contexto global para `patient`/`super_admin`)
- [x] MB8.4 Deducción automática de `tenant_id` desde `doctor`/`appointment` en `AvailabilityService`, `AppointmentService` (incluyendo solapamiento global del paciente) e historial/notificaciones consolidados del paciente
- [x] MB8.5 Actualizar `DatabaseSeeder` con pacientes globales con citas en `clinica-norte` y `clinica-sur`
- [x] MB8.6 Actualizar suite PHPUnit + nuevos tests de Marketplace Unificado y verificar `php artisan test` + Pint en verde
