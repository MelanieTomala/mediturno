# Modelo de datos — MediTurno (PostgreSQL)

> Resultado de la tarea **B0.3**. Esta es la referencia para las migraciones de la fase B2.
> Convenciones: PK `bigint` identity (`$table->id()`), `created_at`/`updated_at` en todas las tablas
> salvo pivotes, fechas con zona horaria (`timestamptz`), zona `America/Guayaquil`.

## Diagrama entidad-relación

```mermaid
erDiagram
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

### `users`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| name | varchar(120) | NOT NULL |
| email | varchar(255) | NOT NULL, UNIQUE (`lower(email)`) |
| password | varchar(255) | NOT NULL (bcrypt) |
| role | varchar(10) | NOT NULL, CHECK `role IN ('admin','doctor','patient')` |
| is_active | boolean | NOT NULL DEFAULT true |
| email_verified_at | timestamptz | NULL |
| remember_token | varchar(100) | NULL |
| created_at / updated_at | timestamptz | |

Índices: `users_role_index (role)`.

### `patients`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| user_id | bigint | NOT NULL, UNIQUE, FK → `users.id` ON DELETE CASCADE |
| document_number | varchar(20) | NOT NULL, UNIQUE |
| birth_date | date | NULL, CHECK `birth_date <= CURRENT_DATE` |
| phone | varchar(20) | NULL |
| created_at / updated_at | timestamptz | |

### `doctors`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| user_id | bigint | NOT NULL, UNIQUE, FK → `users.id` ON DELETE CASCADE |
| license_number | varchar(30) | NOT NULL, UNIQUE |
| phone | varchar(20) | NULL |
| bio | text | NULL |
| is_active | boolean | NOT NULL DEFAULT true |
| created_at / updated_at | timestamptz | |

Índices: `doctors_is_active_index (is_active)`.

### `specialties`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| name | varchar(100) | NOT NULL, UNIQUE (`lower(name)`) |
| description | text | NULL |
| is_active | boolean | NOT NULL DEFAULT true |
| created_at / updated_at | timestamptz | |

### `doctor_specialty`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| doctor_id | bigint | FK → `doctors.id` ON DELETE CASCADE |
| specialty_id | bigint | FK → `specialties.id` ON DELETE RESTRICT |

PK compuesta `(doctor_id, specialty_id)`. Índice `(specialty_id)` para filtrar médicos por especialidad.

### `schedules`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| doctor_id | bigint | NOT NULL, FK → `doctors.id` ON DELETE CASCADE |
| weekday | smallint | NOT NULL, CHECK `weekday BETWEEN 0 AND 6` (0 = domingo, igual que Carbon) |
| start_time | time | NOT NULL |
| end_time | time | NOT NULL, CHECK `start_time < end_time` |
| slot_minutes | smallint | NOT NULL, CHECK `slot_minutes IN (15,20,30,45,60)` |
| created_at / updated_at | timestamptz | |

Índices: `(doctor_id, weekday)`.
El no-solapamiento entre franjas del mismo médico y día se valida en `ScheduleService`
(opcional: constraint `EXCLUDE USING gist` con `btree_gist`, fuera del alcance inicial).

### `blocked_slots`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| doctor_id | bigint | NOT NULL, FK → `doctors.id` ON DELETE CASCADE |
| starts_at | timestamptz | NOT NULL |
| ends_at | timestamptz | NOT NULL, CHECK `starts_at < ends_at` |
| reason | varchar(255) | NULL |
| created_at / updated_at | timestamptz | |

Índices: `(doctor_id, starts_at)`.

### `appointments`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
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
| `appointments_doctor_slot_unique` | `UNIQUE (doctor_id, starts_at) WHERE status = 'confirmed'` | Red de seguridad contra reservas duplicadas (D5) |
| `appointments_doctor_starts_index` | `(doctor_id, starts_at)` | Disponibilidad y agenda del médico |
| `appointments_patient_starts_index` | `(patient_id, starts_at)` | Mis citas y solapamiento del paciente |
| `appointments_status_index` | `(status)` | Dashboard y filtros |

> Las citas `cancelled` quedan fuera del índice único parcial, por eso un slot cancelado
> puede volver a reservarse (RN-10).

### `notifications`
| Columna | Tipo | Restricciones |
|---------|------|---------------|
| id | bigint | PK |
| user_id | bigint | NOT NULL, FK → `users.id` ON DELETE CASCADE |
| type | varchar(50) | NOT NULL (`appointment.confirmed`, `appointment.cancelled`, `appointment.rescheduled`, `appointment.completed`, `appointment.no_show`) |
| data | jsonb | NOT NULL (id de cita, fechas, nombres, motivo) |
| read_at | timestamptz | NULL |
| created_at / updated_at | timestamptz | |

Índices: `(user_id, read_at)`, `(user_id, created_at DESC)`.

> Se usa una tabla propia y no el sistema de notificaciones de Laravel (`morphs` + `uuid`)
> porque es más simple de consultar y suficiente para el registro simulado.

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
