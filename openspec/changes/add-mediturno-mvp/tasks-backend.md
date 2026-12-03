# Tasks — Backend (Laravel + PostgreSQL)

> Orden cronológico. Cada fase depende de las anteriores. Specs de referencia en `./specs/`.
> Convención: cada tarea de endpoint incluye FormRequest + Service + Resource + Policy + Feature test.

## B0. Análisis y diseño
- [x] B0.1 Validar requisitos y reglas de negocio contra `design.md` (resolver Open Questions) → `docs/requirements.md`
- [x] B0.2 Documentar casos de uso principales (reservar, cancelar, reprogramar, gestionar agenda) en `docs/use-cases.md`
- [x] B0.3 Confirmar modelo entidad-relación final (atributos, FKs, índices, constraints) → `docs/database.md`
- [x] B0.4 Definir contrato de API (colección Postman o `docs/api.md`) compartido con frontend → `docs/api.md`

## B1. Configuración del entorno
- [x] B1.1 Inicializar repositorio Git (`.gitignore`, `README.md`, estructura `backend/ frontend/`)
- [x] B1.2 Crear proyecto Laravel en `backend/` (`composer create-project laravel/laravel backend` → Laravel 13.45, PHP 8.4)
- [x] B1.3 Configurar PostgreSQL 16 en Docker (`docker-compose.yml`, puerto `55432`) y crear BD `mediturno` y `mediturno_test`
- [x] B1.4 Instalar Sanctum (`php artisan install:api`) y configurar CORS para `http://localhost:5173`
- [x] B1.5 Crear `config/mediturno.php` (`cancellation_min_hours`, `booking_max_days_ahead`, `allow_patient_overlap`) y fijar `APP_TIMEZONE=America/Guayaquil`
- [x] B1.6 Configurar Pint (`pint.json`) y PHPUnit con `phpunit.xml` apuntando a `mediturno_test`
- [x] B1.7 Crear estructura modular `app/Modules/{Auth,Users,Specialties,Doctors,Schedules,Appointments,Admin,Notifications}`
- [x] B1.8 Handler global de excepciones (`ApiExceptionRenderer`, `ForceJsonResponse`) con formato uniforme (`message`, `errors`, `code`) y `BusinessRuleException` → 409/422

## B2. Persistencia (migraciones, modelos, relaciones)
- [x] B2.1 Migración `users` (+ `role` con CHECK, `is_active`, unique `lower(email)`)
- [x] B2.2 Migraciones `patients` y `doctors` (FK a `users`, campos únicos, CHECK `birth_date`)
- [x] B2.3 Migraciones `specialties` (unique `lower(name)`) y pivot `doctor_specialty` (PK compuesta)
- [x] B2.4 Migración `schedules` (CHECKs de rango, `weekday` y `slot_minutes`)
- [x] B2.5 Migración `blocked_slots` (CHECK `starts_at < ends_at`, índice)
- [x] B2.6 Migración `appointments` (FKs, `status` con CHECK, coherencia cancelación, `cancelled_by` FK a `users`, `cancellation_reason`, `previous_starts_at`, `reschedule_count`, índices) + índice único parcial `WHERE status = 'confirmed'` (`DB::statement`)
- [x] B2.7 Migración `notifications` (`jsonb`, índices)
- [x] B2.8 Modelos Eloquent con `$fillable`, `$casts`, relaciones (`hasOne`, `belongsToMany`, `hasMany`) y scopes (`active()`, `confirmed()`, `between()`, `overlapping()`, `unread()`)
- [x] B2.9 Enums PHP `Role` y `AppointmentStatus` con método `canTransitionTo()`

## B3. Seeders y factories
- [x] B3.1 Factories para todos los modelos (con estados reutilizables en PHPUnit)
- [x] B3.2 `DatabaseSeeder`: 1 admin, 10 especialidades, 20 médicos con agendas, 50 pacientes, 200 citas en distintos estados y notificaciones
- [x] B3.3 Verificar `php artisan migrate:fresh --seed` sin errores y que los tests en `mediturno_test` pasen en limpio (`DatabaseSeederTest`)

## B4. Autenticación y autorización — spec `auth`
- [x] B4.1 `POST /auth/register` (transacción user + patient, devuelve token)
- [x] B4.2 `POST /auth/login` (rechaza inactivos) y `POST /auth/logout`
- [x] B4.3 `GET/PUT /me` (ignora `role`)
- [x] B4.4 Middleware `EnsureRole` (`role:admin,doctor`) registrado en `bootstrap/app.php`
- [x] B4.5 Policies base (`AppointmentPolicy`, `SchedulePolicy`, `DoctorPolicy`, `NotificationPolicy`)
- [x] B4.6 Rate limiting en login (`throttle:login`, 5 intentos/min)
- [x] B4.7 Feature tests: registro, login, logout, 401, 403, 429, recurso ajeno (`AuthTest`, `AuthorizationTest`)

## B5. Especialidades y médicos — specs `specialties`, `doctors`
- [x] B5.1 `GET /specialties` (público, `include_inactive` solo admin) y `GET /specialties/{id}`
- [x] B5.2 `POST/PUT /specialties`, `PATCH /specialties/{id}/deactivate` y `/activate` (admin)
- [x] B5.3 `GET /doctors?specialty_id=` paginado con eager loading y `select` acotado
- [x] B5.4 `POST /doctors` (transacción user + doctor + sync especialidades)
- [x] B5.5 `PUT /doctors/{id}` (admin total, doctor solo `phone`/`bio`)
- [x] B5.6 Feature tests de ambos módulos (`SpecialtiesTest`, `DoctorsTest`, incluye verificación de no N+1 con `DB::enableQueryLog`)

## B6. Agendas y bloqueos — spec `schedules`
- [x] B6.1 CRUD `/doctors/{id}/schedules` y `/schedules/{id}` con validación de solape por día
- [x] B6.2 Impedir eliminar/reducir franja con citas futuras confirmadas (409)
- [x] B6.3 CRUD `/doctors/{id}/blocked-slots` con detección de citas en conflicto (409)
- [x] B6.4 `SlotGenerator` (servicio puro): genera slots de un médico para una fecha a partir de la agenda
- [x] B6.5 Unit tests de `SlotGenerator` (bordes de franja, duración, días sin agenda)
- [x] B6.6 Feature tests de autorización (médico ajeno → 403)

## B7. Citas — spec `appointments` (núcleo crítico)
- [x] B7.1 `AvailabilityService` + `GET /doctors/{id}/availability?date=` (agenda − bloqueos − citas − pasado)
- [x] B7.2 `AppointmentService::book()` con `DB::transaction` + `lockForUpdate()` sobre el médico + revalidación completa
- [x] B7.3 Capturar `UniqueConstraintViolationException` → 409 `SLOT_TAKEN`
- [x] B7.4 `POST /appointments` con validación de especialidad activa/asociada y solape del paciente
- [x] B7.5 `GET /appointments` filtrado por rol + filtros (`status`, `from`, `to`, `doctor_id`) y `GET /appointments/{id}`
- [x] B7.6 `PATCH /appointments/{id}/cancel` (paciente: ventana de 2 h · médico asignado: sin ventana, motivo obligatorio · admin: libre); guardar `cancelled_by` y `cancellation_reason`
- [x] B7.7 `PATCH /appointments/{id}/reschedule` atómico (valida nuevo slot antes de modificar)
- [x] B7.8 `PATCH /appointments/{id}/status` (`completed`/`no_show`, solo citas iniciadas)
- [x] B7.9 Feature tests: camino feliz, slot fuera de jornada, ocupado, solape paciente, transiciones inválidas
- [x] B7.10 Test de concurrencia: dos procesos reservando el mismo slot → una sola cita (ej. `pcntl_fork` o script con requests paralelas)

## B8. Panel administrativo y notificaciones — specs `admin-dashboard`, `notifications`
- [x] B8.1 `GET /admin/dashboard` con consultas agregadas (`count`, `groupBy status`)
- [x] B8.2 `GET /admin/occupancy` (slots totales vs ocupados por médico)
- [x] B8.3 CRUD `/admin/users` + `toggle-active` (revoca tokens, impide autodesactivación)
- [x] B8.4 `NotificationService` invocado desde `AppointmentService` (try/catch no bloqueante)
- [x] B8.5 `GET /notifications` (con `unread_count`) y `PATCH /notifications/{id}/read`
- [x] B8.6 Feature tests de admin y notificaciones

## B9. Consolidación de pruebas PHPUnit y cierre
- [x] B9.1 Auditar cobertura de todos los escenarios `specs/*/spec.md` con Unit y Feature tests en PHPUnit
- [x] B9.2 Tests de integración end-to-end en PHPUnit (flujo completo: registro → catálogo → disponibilidad → reserva → reprogramación → cancelación → atención)
- [x] B9.3 Tests PHPUnit de integridad y concurrencia en PostgreSQL (`mediturno_test`): índice único parcial, rollback transaccional y citas solapadas
- [x] B9.4 Tests PHPUnit de conteo de queries (`DB::enableQueryLog`) en listados críticos (`GET /doctors`, `GET /appointments`, `GET /admin/dashboard`, `GET /admin/occupancy`) para garantizar cero N+1
- [x] B9.5 Verificar matriz completa de autorización (Visitante, Paciente, Médico, Admin) sobre cada ruta protegida
- [x] B9.6 Correr suite completa `php artisan test` y `./vendor/bin/pint --test` en verde sin warnings
- [x] B9.7 Actualizar `README.md` backend (instalación, `.env`, seeders, ejecución de PHPUnit por módulo y suite completa)
