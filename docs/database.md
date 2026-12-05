# Modelo de datos — MediTurno (PostgreSQL)

> Resultado de la tarea **B0.3**, actualizado con soporte multi-tenant (**MB0.2**).
> Convenciones: PK `bigint` identity (`$table->id()`), `created_at`/`updated_at` en todas las tablas
> salvo pivotes, fechas con zona horaria (`timestamptz`), zona por defecto `America/Guayaquil`
> (configurable por clínica en `tenants.timezone`).
> Estrategia multi-tenant: **Shared Database + Shared Schema (`tenant_id`) + PostgreSQL Row-Level Security (RLS)**.

## Diagrama entidad-relación

```mermaid
erDiagram
    tenants ||--o{ users : "pertenece"
    tenants ||--o{ patients : "pertenece"
    tenants ||--o{ doctors : "pertenece"
    tenants ||--o{ specialties : "pertenece"
    tenants ||--o{ doctor_specialty : "pertenece"
    tenants ||--o{ schedules : "pertenece"
    tenants ||--o{ blocked_slots : "pertenece"
    tenants ||--o{ appointments : "pertenece"
    tenants ||--o{ notifications : "pertenece"
    users ||--o| patients : "perfil"
    users ||--o| doctors : "perfil"
    users ||--o{ notifications : recibe
    users ||--o{ appointments : "cancela (cancelled_by)"
    doctors }o--o{ specialties : doctor_specialty
    doctors ||--o{ schedules : define
    doctors ||--o{ blocked_slots : tiene
    doctors ||--o{ appointments : atiende
    patients ||--o{ appointments : reserva
    specialties ||--o{ appointments : clasifica
```

## Tablas

### `tenants`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| name | varchar(120) | NOT NULL |
| slug | varchar(63) | NOT NULL, UNIQUE (`lower(slug)`) |
| status | varchar(20) | NOT NULL DEFAULT `'active'`, CHECK `status IN ('active','suspended')` |
| timezone | varchar(64) | NOT NULL DEFAULT `'America/Guayaquil'` |
| settings | jsonb | NOT NULL DEFAULT `'{}'::jsonb` |
| created_at / updated_at | timestamptz | |

Índices: `tenants_slug_lower_unique (lower(slug))`, `tenants_status_index (status)`.

### `users`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| tenant_id | bigint | NULL (solo `super_admin`), FK → `tenants.id` ON DELETE CASCADE |
| name | varchar(120) | NOT NULL |
| email | varchar(255) | NOT NULL, UNIQUE por tenant o central (ver índices) |
| password | varchar(255) | NOT NULL (bcrypt) |
| role | varchar(20) | NOT NULL, CHECK `role IN ('super_admin','admin','doctor','patient')` |
| is_active | boolean | NOT NULL DEFAULT true |
| email_verified_at | timestamptz | NULL |
| remember_token | varchar(100) | NULL |
| created_at / updated_at | timestamptz | |

Constraints adicionales:
- CHECK de coherencia rol/tenant (`users_tenant_role_coherence_check`):
  `(role = 'super_admin' AND tenant_id IS NULL) OR (role <> 'super_admin' AND tenant_id IS NOT NULL)`.

Índices:
- `users_role_index (role)`
- `users_tenant_id_index (tenant_id)`
- `users_tenant_email_lower_unique`: `UNIQUE (tenant_id, lower(email)) WHERE tenant_id IS NOT NULL`
- `users_central_email_lower_unique`: `UNIQUE (lower(email)) WHERE tenant_id IS NULL`

### `patients`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| tenant_id | bigint | NOT NULL, FK → `tenants.id` ON DELETE CASCADE |
| user_id | bigint | NOT NULL, UNIQUE, FK → `users.id` ON DELETE CASCADE |
| document_number | varchar(20) | NOT NULL, UNIQUE por tenant |
| birth_date | date | NULL, CHECK `birth_date <= CURRENT_DATE` |
| phone | varchar(20) | NULL |
| created_at / updated_at | timestamptz | |

Índices: `patients_tenant_id_index (tenant_id)`, `patients_tenant_document_unique UNIQUE (tenant_id, document_number)`.

### `doctors`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| tenant_id | bigint | NOT NULL, FK → `tenants.id` ON DELETE CASCADE |
| user_id | bigint | NOT NULL, UNIQUE, FK → `users.id` ON DELETE CASCADE |
| license_number | varchar(30) | NOT NULL, UNIQUE por tenant |
| phone | varchar(20) | NULL |
| bio | text | NULL |
| is_active | boolean | NOT NULL DEFAULT true |
| created_at / updated_at | timestamptz | |

Índices: `doctors_tenant_id_index (tenant_id)`, `doctors_is_active_index (is_active)`, `doctors_tenant_license_unique UNIQUE (tenant_id, license_number)`.

### `specialties`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| tenant_id | bigint | NOT NULL, FK → `tenants.id` ON DELETE CASCADE |
| name | varchar(100) | NOT NULL, UNIQUE por tenant (`lower(name)`) |
| description | text | NULL |
| is_active | boolean | NOT NULL DEFAULT true |
| created_at / updated_at | timestamptz | |

Índices: `specialties_tenant_id_index (tenant_id)`, `specialties_tenant_name_lower_unique UNIQUE (tenant_id, lower(name))`.

### `doctor_specialty`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| tenant_id | bigint | NOT NULL, FK → `tenants.id` ON DELETE CASCADE |
| doctor_id | bigint | FK → `doctors.id` ON DELETE CASCADE |
| specialty_id | bigint | FK → `specialties.id` ON DELETE RESTRICT |

PK compuesta `(doctor_id, specialty_id)`. Índices: `doctor_specialty_tenant_id_index (tenant_id)`, `doctor_specialty_specialty_id_index (specialty_id)`.

### `schedules`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| tenant_id | bigint | NOT NULL, FK → `tenants.id` ON DELETE CASCADE |
| doctor_id | bigint | NOT NULL, FK → `doctors.id` ON DELETE CASCADE |
| weekday | smallint | NOT NULL, CHECK `weekday BETWEEN 0 AND 6` (0 = domingo, igual que Carbon) |
| start_time | time | NOT NULL |
| end_time | time | NOT NULL, CHECK `start_time < end_time` |
| slot_minutes | smallint | NOT NULL, CHECK `slot_minutes IN (15,20,30,45,60)` |
| created_at / updated_at | timestamptz | |

Índices: `schedules_tenant_id_index (tenant_id)`, `schedules_doctor_weekday_index (doctor_id, weekday)`.
El no-solapamiento entre franjas del mismo médico y día se valida en `ScheduleService`
(opcional: constraint `EXCLUDE USING gist` con `btree_gist`, fuera del alcance inicial).

### `blocked_slots`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| tenant_id | bigint | NOT NULL, FK → `tenants.id` ON DELETE CASCADE |
| doctor_id | bigint | NOT NULL, FK → `doctors.id` ON DELETE CASCADE |
| starts_at | timestamptz | NOT NULL |
| ends_at | timestamptz | NOT NULL, CHECK `starts_at < ends_at` |
| reason | varchar(255) | NULL |
| created_at / updated_at | timestamptz | |

Índices: `blocked_slots_tenant_id_index (tenant_id)`, `blocked_slots_doctor_starts_index (doctor_id, starts_at)`.

### `appointments`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| tenant_id | bigint | NOT NULL, FK → `tenants.id` ON DELETE CASCADE |
| patient_id | bigint | NOT NULL, FK → `patients.id` ON DELETE RESTRICT |
| doctor_id | bigint | NOT NULL, FK → `doctors.id` ON DELETE RESTRICT |
| specialty_id | bigint | NOT NULL, FK → `specialties.id` ON DELETE RESTRICT |
| starts_at | timestamptz | NOT NULL |
| ends_at | timestamptz | NOT NULL, CHECK `starts_at < ends_at` |
| status | varchar(12) | NOT NULL DEFAULT `'confirmed'`, CHECK `status IN ('confirmed','cancelled','completed','no_show')` |
| reason | text | NULL (motivo de consulta del paciente) |
| cancelled_at | timestamptz | NULL |
| cancelled_by | bigint | NULL, FK → `users.id` ON DELETE SET NULL |
| cancellation_reason | text | NULL |
| previous_starts_at | timestamptz | NULL (último horario antes de reprogramar) |
| reschedule_count | smallint | NOT NULL DEFAULT 0 |
| created_at / updated_at | timestamptz | |

Constraints adicionales:
- CHECK de coherencia de cancelación:
  `(status = 'cancelled') = (cancelled_at IS NOT NULL)`.

Índices:
| Nombre | Definición | Propósito |
|--------|-----------|-----------|
| `appointments_tenant_id_index` | `(tenant_id)` | Aislamiento y filtrado por clínica |
| `appointments_tenant_doctor_slot_unique` | `UNIQUE (tenant_id, doctor_id, starts_at) WHERE status = 'confirmed'` | Red de seguridad contra reservas duplicadas por clínica (D5 / M6) |
| `appointments_doctor_starts_index` | `(doctor_id, starts_at)` | Disponibilidad y agenda del médico |
| `appointments_patient_starts_index` | `(patient_id, starts_at)` | Mis citas y solapamiento del paciente |
| `appointments_status_index` | `(status)` | Dashboard y filtros |

> Las citas `cancelled` quedan fuera del índice único parcial, por eso un slot cancelado
> puede volver a reservarse (RN-10).

### `notifications`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| tenant_id | bigint | NOT NULL, FK → `tenants.id` ON DELETE CASCADE |
| user_id | bigint | NOT NULL, FK → `users.id` ON DELETE CASCADE |
| type | varchar(50) | NOT NULL (`appointment.confirmed`, `appointment.cancelled`, `appointment.rescheduled`, `appointment.completed`, `appointment.no_show`) |
| data | jsonb | NOT NULL (id de cita, fechas, nombres, motivo) |
| read_at | timestamptz | NULL |
| created_at / updated_at | timestamptz | |

Índices: `notifications_tenant_id_index (tenant_id)`, `(user_id, read_at)`, `(user_id, created_at DESC)`.

> Se usa una tabla propia y no el sistema de notificaciones de Laravel (`morphs` + `uuid`)
> porque es más simple de consultar y suficiente para el registro simulado.

## Aislamiento en PostgreSQL (Row-Level Security)

Como segunda línea de defensa complementaria al Global Scope de Eloquent (`BelongsToTenant`), se habilita **Row-Level Security (RLS)** en las 8 tablas de dominio (`patients`, `doctors`, `specialties`, `doctor_specialty`, `schedules`, `blocked_slots`, `appointments`, `notifications`) con la política `tenant_isolation`:

```sql
USING (
    current_setting('app.current_tenant_id', true) IS NULL
    OR current_setting('app.current_tenant_id', true) = ''
    OR tenant_id = current_setting('app.current_tenant_id', true)::bigint
)
WITH CHECK (
    current_setting('app.current_tenant_id', true) IS NULL
    OR current_setting('app.current_tenant_id', true) = ''
    OR tenant_id = current_setting('app.current_tenant_id', true)::bigint
)
```

- Cuando el middleware `ResolveTenant` fija `app.current_tenant_id`, PostgreSQL restringe automáticamente cualquier consulta o escritura al `tenant_id` activo (aplicable a roles de base de datos sin privilegio `BYPASSRLS`).
- Cuando `app.current_tenant_id` no está definido o está vacío, las migraciones y consultas administrativas centrales pueden operar sin bloqueo.

### Tablas de soporte de Laravel
`personal_access_tokens` (Sanctum), `password_reset_tokens`, `sessions`, `cache`, `jobs`
(se generan con las migraciones por defecto; `jobs` no se usa).

## Políticas de borrado

- No se borran citas, médicos ni especialidades con historial: se **desactivan** (`is_active = false`).
- `ON DELETE RESTRICT` en `appointments` protege el historial ante borrados accidentales.

## Volumen de datos de prueba (`DatabaseSeeder`)

| Tabla | Cantidad inicial |
|-------|------------------|
| users (admin) | 1 |
| specialties | 10 |
| doctors | 20 |
| patients | 50 |
| schedules | ~5 por médico |
| appointments | ~200 |
