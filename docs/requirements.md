# Requisitos — MediTurno

> Resultado de la tarea **B0.1**. Fuente: [`contex.md`](../contex.md) y
> [`openspec/changes/add-mediturno-mvp`](../openspec/changes/add-mediturno-mvp/).
> Cada requisito apunta a la spec OpenSpec que lo detalla con escenarios verificables.

## 1. Actores

| Actor | Descripción |
|-------|-------------|
| Visitante | Usuario no autenticado. Consulta catálogo y se registra. |
| Paciente (`patient`) | Gestiona sus propias citas. |
| Médico (`doctor`) | Gestiona su agenda y las citas asignadas. |
| Administrador (`admin`) | Gestiona usuarios, médicos, especialidades y todas las citas. |

## 2. Requisitos funcionales

| ID | Requisito | Actor | Spec |
|----|-----------|-------|------|
| RF-01 | Registrarse como paciente | Visitante | `auth` |
| RF-02 | Iniciar y cerrar sesión | Todos | `auth` |
| RF-03 | Consultar y editar perfil propio | Autenticado | `auth` |
| RF-04 | Consultar especialidades activas | Visitante | `specialties` |
| RF-05 | Crear, editar y desactivar especialidades | Admin | `specialties` |
| RF-06 | Consultar médicos filtrando por especialidad | Visitante | `doctors` |
| RF-07 | Registrar y editar médicos con sus especialidades | Admin | `doctors` |
| RF-08 | Editar teléfono y biografía propios | Médico | `doctors` |
| RF-09 | Definir franjas semanales y duración de turno | Médico, Admin | `schedules` |
| RF-10 | Registrar bloqueos de agenda | Médico, Admin | `schedules` |
| RF-11 | Consultar disponibilidad por médico y fecha | Autenticado | `appointments` |
| RF-12 | Reservar cita | Paciente | `appointments` |
| RF-13 | Consultar citas propias / asignadas / todas | Paciente, Médico, Admin | `appointments` |
| RF-14 | Cancelar cita | Paciente, Médico, Admin | `appointments` |
| RF-15 | Reprogramar cita | Paciente, Admin | `appointments` |
| RF-16 | Marcar cita como `completed` o `no_show` | Médico, Admin | `appointments` |
| RF-17 | Consultar indicadores generales | Admin | `admin-dashboard` |
| RF-18 | Gestionar usuarios (crear, editar, activar/desactivar) | Admin | `admin-dashboard` |
| RF-19 | Consultar ocupación de agendas | Admin | `admin-dashboard` |
| RF-20 | Recibir y marcar notificaciones como leídas | Autenticado | `notifications` |

## 3. Reglas de negocio (validadas en el backend)

| ID | Regla | Respuesta si se viola |
|----|-------|-----------------------|
| RN-01 | Un paciente solo ve y gestiona sus propias citas. | `403` |
| RN-02 | Un médico solo gestiona su agenda y sus citas. | `403` |
| RN-03 | Una cita tiene paciente, médico, especialidad activa del médico y slot válido. | `422` |
| RN-04 | El slot debe coincidir exactamente con la agenda del médico. | `422` |
| RN-05 | Un médico no puede tener dos citas `confirmed` en el mismo slot. | `409 SLOT_TAKEN` |
| RN-06 | Un paciente no puede tener citas `confirmed` solapadas. | `409 PATIENT_OVERLAP` |
| RN-07 | No se reserva en el pasado ni a más de 60 días. | `422` |
| RN-08 | No se reserva sobre un bloqueo de agenda. | `409 SLOT_BLOCKED` |
| RN-09 | El paciente cancela con ≥ 2 h de anticipación; el médico sin límite pero con motivo; el admin sin límite. | `422 CANCELLATION_WINDOW_CLOSED` / `422` |
| RN-10 | Una cita cancelada libera su slot. | — |
| RN-11 | La reprogramación valida el nuevo slot antes de modificar la cita (atómica). | `409` / `422` |
| RN-12 | Solo se cambia de estado desde `confirmed`; `completed`/`no_show` solo si la cita ya inició. | `422 INVALID_STATUS_TRANSITION` |
| RN-13 | Una especialidad inactiva no acepta reservas nuevas. | `422` |
| RN-14 | No se elimina una franja ni se crea un bloqueo que deje citas futuras confirmadas en conflicto. | `409 SCHEDULE_CONFLICT` |
| RN-15 | Un admin no puede desactivarse a sí mismo. | `422` |
| RN-16 | Usuarios inactivos no pueden iniciar sesión. | `403` |

## 4. Requisitos no funcionales

| ID | Requisito | Criterio de aceptación |
|----|-----------|------------------------|
| RNF-01 | Seguridad | Contraseñas con bcrypt; rutas protegidas con Sanctum; rate limit de 5 intentos/min en login. |
| RNF-02 | Integridad | Cero citas duplicadas bajo concurrencia (transacción + índice único parcial). |
| RNF-03 | Calidad y eficiencia | Suite PHPUnit completa (Unit + Feature + integridad/transacciones) en verde; cero consultas N+1 en listados críticos verificado en PHPUnit. |
| RNF-04 | Consistencia de API | Formato de error uniforme y códigos HTTP según `docs/api.md`. |
| RNF-05 | Zona horaria | Única: `America/Guayaquil` (UTC-5). |
| RNF-06 | Mantenibilidad | Monolito modular por dominio; controladores delgados; lógica en `Services`. |
| RNF-07 | Reproducibilidad | `migrate:fresh --seed` genera un entorno completo con datos ficticios. |
| RNF-08 | Privacidad | Solo datos ficticios; sin información clínica. |
| RNF-09 | Usabilidad | Interfaz responsiva con estados de carga, vacío y error. |

## 5. Decisiones resueltas

| Tema | Decisión |
|------|----------|
| Estado `pending` | Omitido: la reserva válida se confirma automáticamente. |
| Roles | Columna `users.role` (3 roles fijos). |
| Médico ↔ especialidad | Muchos a muchos. |
| Solapamiento del paciente | Prohibido. |
| Cancelación por el médico | Permitida, sin límite de tiempo, con motivo obligatorio. |
| Zona horaria | Única, Ecuador continental. |
| Reprogramación | Actualiza la misma cita y guarda `previous_starts_at` + `reschedule_count`. |
| Notificaciones | Registro interno en la base de datos (simulado). |
| Pruebas backend | Prioridad en PHPUnit (Unit, Feature, concurrencia y no N+1); k6 omitido del alcance. |
