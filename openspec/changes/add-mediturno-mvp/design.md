# Design: add-mediturno-mvp

## Context

Aplicación SPA (React) + API REST (Laravel) + PostgreSQL. Alcance académico controlado.
El riesgo técnico principal es la **consistencia de reservas bajo concurrencia**.

## Goals / Non-Goals

**Goals**
- Ciclo completo de reserva con reglas de negocio validadas en servidor.
- Autorización por rol y por propiedad del recurso.
- Suite completa de pruebas automatizadas con PHPUnit (unitarias, feature, integridad y no N+1).

**Non-Goals**
- Microservicios, colas, Redis, pruebas de carga externas (k6), proveedores externos de notificaciones, pagos, datos clínicos.

## Decisions

### D1. Autenticación con Laravel Sanctum (tokens Bearer)
- El frontend guarda el token en memoria + `localStorage` y lo envía en `Authorization: Bearer`.
- Alternativa: cookies SPA de Sanctum (más seguro ante XSS, pero requiere mismo dominio y CSRF).
  Se elige token por simplicidad en desarrollo, Postman y pruebas API.

### D2. Rol como columna en `users`
- `users.role` ∈ {`admin`,`doctor`,`patient`} con CHECK constraint.
- Alternativa: tabla `roles` + pivot. Descartada: solo hay 3 roles fijos, sin permisos dinámicos.
- Middleware `role:admin,doctor` + Policies para propiedad de recursos.

### D3. Confirmación automática de citas
- Una reserva válida se crea con estado `confirmed`. Se omite `pending`.
- Transiciones permitidas:

```mermaid
stateDiagram-v2
    [*] --> confirmed: reservar
    confirmed --> cancelled: cancelar (paciente, médico o admin)
    confirmed --> completed: médico marca atendida
    confirmed --> no_show: médico marca inasistencia
    cancelled --> [*]
    completed --> [*]
    no_show --> [*]
```

### D4. Modelo de agenda: plantilla semanal + slots derivados
- `schedules`: (doctor_id, weekday 0–6, start_time, end_time, slot_minutes).
- Los slots NO se persisten; se calculan al consultar disponibilidad:
  slots de la plantilla − bloqueos (`blocked_slots`) − citas `confirmed` − slots pasados.
- Alternativa: pre-generar slots en tabla. Descartada: más datos y sincronización compleja.

### D5. Concurrencia en reservas (defensa en profundidad)
1. `DB::transaction()` con `SELECT ... FOR UPDATE` sobre la fila del médico (serializa reservas por médico).
2. Revalidación dentro de la transacción (slot válido, no bloqueado, libre, paciente sin solapamiento).
3. **Índice único parcial** en PostgreSQL como red de seguridad final:
   `CREATE UNIQUE INDEX appointments_doctor_slot_unique ON appointments (doctor_id, starts_at) WHERE status = 'confirmed';`
4. Si el índice dispara `UniqueConstraintViolation`, la API responde `409`.

### D6. Reglas configurables (`config/mediturno.php`)
- `cancellation_min_hours` = 2 (no se cancela con menos de 2 h de anticipación).
- `booking_max_days_ahead` = 60.
- `allow_patient_overlap` = false (un paciente no puede tener dos citas solapadas).

### D7. Reprogramación atómica
En una sola transacción: bloquear médico(s) involucrados (ordenados por `id` para evitar deadlocks)
→ validar nuevo slot → actualizar `starts_at/ends_at` (y `doctor_id` si cambia) de la misma cita.
Si falla la validación, la cita original permanece intacta. Para trazabilidad se guardan
`previous_starts_at` (horario anterior) y se incrementa `reschedule_count`.
Alternativa: cancelar y crear una cita nueva enlazada. Descartada: duplica filas y complica los reportes.

### D8. Notificaciones simuladas
Tabla `notifications` escrita de forma síncrona por un `NotificationService` invocado desde
los servicios de citas. Sin colas ni correo real.

### D9. Frontend
- React + Vite, React Router (rutas protegidas por rol), TanStack Query (cache/invalidación),
  Axios (interceptor de token y de 401), React Hook Form + Zod (formularios).
- Estructura por features con patrón contenedor-presentacional:

```
src/
├── app/            # router, providers, layout
├── api/            # cliente axios + funciones por recurso
├── features/
│   ├── auth/  specialties/  doctors/  schedules/
│   ├── appointments/  admin/  notifications/
├── components/ui/  # componentes presentacionales reutilizables
└── lib/            # utilidades (fechas, formato de errores)
```

### D10. Zona horaria única: Ecuador
- Todo el sistema opera en `America/Guayaquil` (UTC-5, sin horario de verano).
- Backend: `APP_TIMEZONE=America/Guayaquil`; columnas `timestamptz`; la API devuelve ISO 8601 con offset (`2026-12-07T08:00:00-05:00`).
- Frontend: `dayjs` con plugin `timezone` fijado en `America/Guayaquil`, independiente de la zona del navegador.
- Alternativa: zona por usuario. Descartada: complejidad innecesaria para un sistema de un solo país.
- Nota: Galápagos (UTC-6) queda fuera; si se necesitara, se pasaría a zona por médico.

## Data Model

```mermaid
erDiagram
    users ||--o| patients : has
    users ||--o| doctors : has
    doctors }o--o{ specialties : doctor_specialty
    doctors ||--o{ schedules : defines
    doctors ||--o{ blocked_slots : has
    doctors ||--o{ appointments : attends
    patients ||--o{ appointments : books
    specialties ||--o{ appointments : for
    users ||--o{ notifications : receives

    users {
        bigint id PK
        string name
        string email UK
        string password
        string role
        boolean is_active
    }
    patients {
        bigint id PK
        bigint user_id FK
        string document_number UK
        date birth_date
        string phone
    }
    doctors {
        bigint id PK
        bigint user_id FK
        string license_number UK
        string phone
        text bio
        boolean is_active
    }
    specialties {
        bigint id PK
        string name UK
        text description
        boolean is_active
    }
    doctor_specialty {
        bigint doctor_id FK
        bigint specialty_id FK
    }
    schedules {
        bigint id PK
        bigint doctor_id FK
        smallint weekday
        time start_time
        time end_time
        smallint slot_minutes
    }
    blocked_slots {
        bigint id PK
        bigint doctor_id FK
        timestamptz starts_at
        timestamptz ends_at
        string reason
    }
    appointments {
        bigint id PK
        bigint patient_id FK
        bigint doctor_id FK
        bigint specialty_id FK
        timestamptz starts_at
        timestamptz ends_at
        string status
        text reason
        timestamptz cancelled_at
        bigint cancelled_by FK
        text cancellation_reason
        timestamptz previous_starts_at
        smallint reschedule_count
    }
    notifications {
        bigint id PK
        bigint user_id FK
        string type
        json data
        timestamptz read_at
    }
```

### Constraints e índices clave
- `schedules`: CHECK `start_time < end_time`, CHECK `slot_minutes IN (15,20,30,45,60)`; sin solapes por médico/día (validado en servicio).
- `appointments`: índice único parcial (D5); índices `(patient_id, starts_at)`, `(doctor_id, starts_at)`, `(status)`.
- `blocked_slots`: CHECK `starts_at < ends_at`; índice `(doctor_id, starts_at)`.

## API Overview (`/api/v1`)

> Resumen. El contrato detallado (bodies, respuestas, códigos de error) está en [`docs/api.md`](../../../docs/api.md).

| Método | Ruta | Rol |
|-------|------|-----|
| POST | `/auth/register` | público (crea paciente) |
| POST | `/auth/login` · `/auth/logout` | público · autenticado |
| GET/PUT | `/me` | autenticado |
| GET | `/specialties` · `/specialties/{id}` | público |
| POST/PUT/PATCH | `/specialties` · `/specialties/{id}` · `/specialties/{id}/deactivate` | admin |
| GET | `/doctors?specialty_id=` · `/doctors/{id}` | público |
| POST/PUT | `/doctors` · `/doctors/{id}` | admin |
| GET/POST/PUT/DELETE | `/doctors/{id}/schedules` · `/schedules/{id}` | admin, doctor dueño |
| GET/POST/DELETE | `/doctors/{id}/blocked-slots` · `/blocked-slots/{id}` | admin, doctor dueño |
| GET | `/doctors/{id}/availability?date=YYYY-MM-DD` | autenticado |
| GET/POST | `/appointments` | patient (propias), doctor (propias), admin (todas) |
| GET | `/appointments/{id}` | dueño / admin |
| PATCH | `/appointments/{id}/cancel` | patient dueño (≥ 2 h), doctor asignado (con motivo), admin |
| PATCH | `/appointments/{id}/reschedule` | patient dueño, admin |
| PATCH | `/appointments/{id}/status` | doctor dueño, admin |
| GET | `/admin/dashboard` · `/admin/occupancy` | admin |
| GET/POST/PUT/PATCH | `/admin/users` · `/admin/users/{id}` · `/admin/users/{id}/toggle-active` | admin |
| GET/PATCH | `/notifications` · `/notifications/{id}/read` | autenticado |

## Risks / Trade-offs

- **Token en localStorage → riesgo XSS.** Mitigación: sanitizar render, CSP básica; documentar alternativa cookies.
- **Bloqueo por médico reduce paralelismo** en reservas del mismo médico. Aceptable: el volumen por médico es bajo.
- **Slots calculados al vuelo** cuestan CPU en consultas de disponibilidad. Mitigación: consultas acotadas a un día, índices en `(doctor_id, starts_at)` y eager loading verificado con tests PHPUnit de conteo de queries.

