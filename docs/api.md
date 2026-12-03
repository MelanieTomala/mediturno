# Contrato de API — MediTurno v1

> Resultado de la tarea **B0.4**. Contrato compartido entre backend (Laravel) y frontend (React).
> El frontend puede mockear estas respuestas con MSW mientras el backend se implementa.

## Convenciones generales

- **Base URL:** `http://localhost:8080/api/v1` (puerto 8080 en desarrollo local)
- **Formato:** JSON, claves en `snake_case`. Encabezados: `Accept: application/json`, `Content-Type: application/json`.
- **Autenticación:** `Authorization: Bearer <token>` (Laravel Sanctum).
- **Fechas:** ISO 8601 con offset de Ecuador, p. ej. `2026-12-07T08:00:00-05:00`. Fechas simples: `YYYY-MM-DD`. Horas: `HH:mm`.
- **Paginación:** `?page=1&per_page=15` (máx. 100). Respuesta:

```json
{
  "data": [],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "last_page": 4, "per_page": 15, "total": 52 }
}
```

### Formato de error

```json
{
  "message": "El horario seleccionado ya no está disponible.",
  "code": "SLOT_TAKEN",
  "errors": { "starts_at": ["El horario seleccionado ya no está disponible."] }
}
```

| HTTP | Cuándo | `code` |
|------|--------|--------|
| 401 | Sin token o token inválido | `UNAUTHENTICATED` |
| 403 | Rol o propiedad no autorizados; usuario inactivo | `FORBIDDEN`, `USER_INACTIVE` |
| 404 | Recurso inexistente | `NOT_FOUND` |
| 409 | Conflicto de horario | `SLOT_TAKEN`, `PATIENT_OVERLAP`, `SLOT_BLOCKED`, `SCHEDULE_CONFLICT` |
| 422 | Validación o regla de negocio | `VALIDATION_ERROR`, `CANCELLATION_WINDOW_CLOSED`, `INVALID_STATUS_TRANSITION`, `SPECIALTY_INACTIVE` |
| 429 | Demasiados intentos (login) | `TOO_MANY_REQUESTS` |

### Recursos comunes

**UserResource**
```json
{ "id": 7, "name": "Ana Torres", "email": "ana@example.com", "role": "patient", "is_active": true,
  "patient": { "id": 3, "document_number": "0912345678", "birth_date": "1995-04-10", "phone": "0991234567" },
  "doctor": null }
```

**SpecialtyResource**
```json
{ "id": 2, "name": "Cardiología", "description": "Corazón y sistema circulatorio", "is_active": true }
```

**DoctorResource**
```json
{ "id": 5, "name": "Dr. Luis Mena", "license_number": "MSP-12345", "phone": "0987654321",
  "bio": "15 años de experiencia", "is_active": true,
  "specialties": [ { "id": 2, "name": "Cardiología" } ] }
```

**AppointmentResource**
```json
{ "id": 120, "status": "confirmed",
  "starts_at": "2026-12-07T08:00:00-05:00", "ends_at": "2026-12-07T08:30:00-05:00",
  "reason": "Control anual",
  "patient": { "id": 3, "name": "Ana Torres" },
  "doctor": { "id": 5, "name": "Dr. Luis Mena" },
  "specialty": { "id": 2, "name": "Cardiología" },
  "cancelled_at": null, "cancelled_by": null, "cancellation_reason": null,
  "previous_starts_at": null, "reschedule_count": 0,
  "can_cancel": true, "can_reschedule": true }
```
> `can_cancel` / `can_reschedule` los calcula el backend para el usuario actual; el frontend
> solo los usa para habilitar botones (el backend vuelve a validar).

---

## 1. Autenticación

### `POST /auth/register` — público
```json
{ "name": "Ana Torres", "email": "ana@example.com", "password": "secret123",
  "password_confirmation": "secret123", "document_number": "0912345678",
  "birth_date": "1995-04-10", "phone": "0991234567" }
```
`201` → `{ "token": "1|abc...", "user": UserResource }` · `422`

### `POST /auth/login` — público (throttle 5/min)
```json
{ "email": "ana@example.com", "password": "secret123" }
```
`200` → `{ "token": "...", "user": UserResource }` · `401` · `403 USER_INACTIVE` · `429`

### `POST /auth/logout` — autenticado
`204`

### `GET /me` — autenticado
`200` → `UserResource`

### `PUT /me` — autenticado
```json
{ "name": "Ana T.", "phone": "0990000000", "current_password": "secret123", "password": "nuevo1234", "password_confirmation": "nuevo1234" }
```
Campos opcionales; cambiar contraseña exige `current_password`. `role` se ignora. `200` → `UserResource` · `422`

## 2. Especialidades

| Método | Ruta | Rol | Respuesta |
|--------|------|-----|-----------|
| GET | `/specialties` | público (`?include_inactive=1` solo admin) | `200` lista (sin paginar) |
| GET | `/specialties/{id}` | público | `200` · `404` |
| POST | `/specialties` | admin | `201` · `422` |
| PUT | `/specialties/{id}` | admin | `200` · `422` |
| PATCH | `/specialties/{id}/deactivate` | admin | `200` |
| PATCH | `/specialties/{id}/activate` | admin | `200` |

Body POST/PUT: `{ "name": "Cardiología", "description": "..." }`

## 3. Médicos

| Método | Ruta | Rol | Respuesta |
|--------|------|-----|-----------|
| GET | `/doctors?specialty_id=&search=&page=` | público | `200` paginado de `DoctorResource` |
| GET | `/doctors/{id}` | público | `200` · `404` |
| POST | `/doctors` | admin | `201` · `422` |
| PUT | `/doctors/{id}` | admin (todo), doctor dueño (`phone`, `bio`) | `200` · `403` · `422` |

Body POST:
```json
{ "name": "Dr. Luis Mena", "email": "lmena@example.com", "password": "secret123",
  "license_number": "MSP-12345", "phone": "0987654321", "bio": "...", "specialty_ids": [2, 4] }
```

## 4. Agendas y bloqueos

### Franjas
| Método | Ruta | Rol |
|--------|------|-----|
| GET | `/doctors/{id}/schedules` | autenticado |
| POST | `/doctors/{id}/schedules` | admin, doctor dueño |
| PUT | `/schedules/{id}` | admin, doctor dueño |
| DELETE | `/schedules/{id}` | admin, doctor dueño |

Body: `{ "weekday": 1, "start_time": "08:00", "end_time": "12:00", "slot_minutes": 30 }`
Respuestas: `201/200/204` · `403` · `422` (rango, duración, solape) · `409 SCHEDULE_CONFLICT` (citas futuras afectadas)

### Bloqueos
| Método | Ruta | Rol |
|--------|------|-----|
| GET | `/doctors/{id}/blocked-slots?from=&to=` | admin, doctor dueño |
| POST | `/doctors/{id}/blocked-slots` | admin, doctor dueño |
| DELETE | `/blocked-slots/{id}` | admin, doctor dueño |

Body: `{ "starts_at": "2026-12-24T08:00:00-05:00", "ends_at": "2026-12-24T18:00:00-05:00", "reason": "Feriado" }`
`409 SCHEDULE_CONFLICT`:
```json
{ "message": "Existen citas confirmadas en el rango.", "code": "SCHEDULE_CONFLICT",
  "conflicts": [ { "id": 120, "starts_at": "2026-12-24T09:00:00-05:00", "patient": "Ana Torres" } ] }
```

## 5. Disponibilidad y citas

### `GET /doctors/{id}/availability?date=2026-12-07` — autenticado
```json
{ "doctor_id": 5, "date": "2026-12-07", "timezone": "America/Guayaquil",
  "slots": [
    { "starts_at": "2026-12-07T08:00:00-05:00", "ends_at": "2026-12-07T08:30:00-05:00" },
    { "starts_at": "2026-12-07T09:00:00-05:00", "ends_at": "2026-12-07T09:30:00-05:00" }
  ] }
```
`200` (lista vacía si no atiende) · `422` (fecha pasada o > 60 días)

### `GET /appointments` — autenticado
Filtros: `status`, `from`, `to`, `doctor_id`, `patient_id` (admin), `specialty_id`, `scope=upcoming|past`.
Alcance según rol: paciente → propias; médico → asignadas; admin → todas. `200` paginado.

### `GET /appointments/{id}` — dueño (paciente o médico) / admin
`200` · `403` · `404`

### `POST /appointments` — paciente
```json
{ "doctor_id": 5, "specialty_id": 2, "starts_at": "2026-12-07T08:00:00-05:00", "reason": "Control anual" }
```
`ends_at` lo calcula el backend. `201` → `AppointmentResource` · `422` · `409 SLOT_TAKEN | PATIENT_OVERLAP | SLOT_BLOCKED`

### `PATCH /appointments/{id}/cancel`
| Rol | Regla | Body |
|-----|-------|------|
| paciente dueño | ≥ 2 h antes | `{ "cancellation_reason": "opcional" }` |
| médico asignado | sin límite | `{ "cancellation_reason": "obligatorio" }` |
| admin | sin límite | `{ "cancellation_reason": "opcional" }` |

`200` → `AppointmentResource` · `403` · `422 CANCELLATION_WINDOW_CLOSED | INVALID_STATUS_TRANSITION | VALIDATION_ERROR`

### `PATCH /appointments/{id}/reschedule` — paciente dueño (≥ 2 h antes), admin
```json
{ "starts_at": "2026-12-09T10:00:00-05:00", "doctor_id": 5 }
```
`doctor_id` opcional (debe tener la misma especialidad). `200` · `403` · `409` · `422`

### `PATCH /appointments/{id}/status` — médico asignado, admin
```json
{ "status": "completed" }
```
Valores: `completed`, `no_show`. `200` · `403` · `422 INVALID_STATUS_TRANSITION`

## 6. Administración

### `GET /admin/dashboard?from=2026-12-01&to=2026-12-31` — admin
```json
{ "totals": { "patients": 50, "active_doctors": 20, "active_specialties": 10, "appointments_today": 14 },
  "appointments_by_status": { "confirmed": 80, "cancelled": 12, "completed": 95, "no_show": 6 } }
```

### `GET /admin/occupancy?from=&to=&specialty_id=` — admin
```json
{ "data": [ { "doctor": { "id": 5, "name": "Dr. Luis Mena" },
              "total_slots": 160, "occupied_slots": 112, "occupancy_rate": 70.0 } ] }
```

### Usuarios — admin
| Método | Ruta | Notas |
|--------|------|-------|
| GET | `/admin/users?role=&search=&is_active=` | paginado |
| GET | `/admin/users/{id}` | |
| POST | `/admin/users` | crea `admin` o `patient` (médicos vía `/doctors`) |
| PUT | `/admin/users/{id}` | |
| PATCH | `/admin/users/{id}/toggle-active` | revoca tokens al desactivar; `422` si es él mismo |

## 7. Notificaciones

### `GET /notifications?unread=1` — autenticado
```json
{ "data": [ { "id": 33, "type": "appointment.cancelled",
              "data": { "appointment_id": 120, "starts_at": "2026-12-07T08:00:00-05:00",
                        "doctor": "Dr. Luis Mena", "cancellation_reason": "Emergencia" },
              "read_at": null, "created_at": "2026-12-05T14:10:00-05:00" } ],
  "meta": { "unread_count": 3, "current_page": 1, "last_page": 1, "per_page": 15, "total": 3 } }
```

### `PATCH /notifications/{id}/read` — dueño
`200` · `403`

### `PATCH /notifications/read-all` — autenticado
`204`

## Matriz de permisos

| Recurso / acción | Visitante | Paciente | Médico | Admin |
|------------------|:--:|:--:|:--:|:--:|
| Catálogo (especialidades, médicos) | ✅ | ✅ | ✅ | ✅ |
| Gestionar especialidades / médicos | — | — | perfil propio | ✅ |
| Gestionar agenda y bloqueos | — | — | propia | ✅ |
| Consultar disponibilidad | — | ✅ | ✅ | ✅ |
| Reservar | — | ✅ | — | — |
| Ver citas | — | propias | asignadas | todas |
| Cancelar | — | propias (≥ 2 h) | asignadas (con motivo) | todas |
| Reprogramar | — | propias (≥ 2 h) | — | todas |
| Marcar `completed` / `no_show` | — | — | asignadas | todas |
| Dashboard, ocupación, usuarios | — | — | — | ✅ |
