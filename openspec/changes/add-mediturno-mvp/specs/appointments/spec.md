## ADDED Requirements

### Requirement: Consulta de disponibilidad
El sistema SHALL calcular los slots disponibles de un médico para una fecha como:
slots de su agenda semanal − bloqueos − citas `confirmed` − slots ya pasados.
La fecha MUST estar entre hoy y `booking_max_days_ahead` (60 días).

#### Scenario: Día con agenda
- **WHEN** un usuario autenticado llama `GET /doctors/{id}/availability?date=2026-12-07`
- **THEN** recibe la lista de slots `{starts_at, ends_at}` libres, ordenados

#### Scenario: Día sin agenda
- **WHEN** el médico no atiende ese día de la semana
- **THEN** recibe una lista vacía con `200`

#### Scenario: Fecha fuera de rango
- **WHEN** la fecha es pasada o supera el máximo permitido
- **THEN** el sistema responde `422`

### Requirement: Reserva de cita
El sistema SHALL permitir a un paciente reservar un slot indicando médico, especialidad,
`starts_at` y motivo opcional. La cita se crea con estado `confirmed`.
El backend MUST validar que:
- la especialidad está activa y pertenece al médico;
- el slot coincide exactamente con la agenda del médico;
- el slot es futuro y no está bloqueado ni ocupado;
- el paciente no tiene otra cita `confirmed` solapada.

#### Scenario: Reserva exitosa
- **WHEN** un paciente reserva un slot libre y válido
- **THEN** el sistema crea la cita `confirmed`, registra una notificación y responde `201`

#### Scenario: Slot fuera de jornada
- **WHEN** `starts_at` no coincide con un slot de la agenda
- **THEN** el sistema responde `422`

#### Scenario: Slot ocupado
- **WHEN** el slot ya tiene una cita confirmada
- **THEN** el sistema responde `409` con código `SLOT_TAKEN`

#### Scenario: Solapamiento del paciente
- **WHEN** el paciente ya tiene una cita confirmada que se superpone
- **THEN** el sistema responde `409` con código `PATIENT_OVERLAP`

### Requirement: Protección ante reservas concurrentes
El sistema MUST garantizar que nunca existan dos citas `confirmed` para el mismo médico y
`starts_at`, aun con solicitudes simultáneas, usando transacción con bloqueo de fila del médico
y un índice único parcial en PostgreSQL.

#### Scenario: Dos reservas simultáneas al mismo slot
- **WHEN** dos pacientes envían la reserva del mismo slot al mismo tiempo
- **THEN** exactamente una recibe `201` y la otra `409`
- **AND** la base de datos contiene una sola cita confirmada para ese slot

### Requirement: Consulta de citas
El sistema SHALL listar citas según el rol: el paciente ve las propias, el médico las de su
agenda y el admin todas; con filtros por estado y rango de fechas, paginadas.

#### Scenario: Paciente lista sus citas
- **WHEN** un paciente llama `GET /appointments?status=confirmed`
- **THEN** recibe solo sus citas confirmadas con médico y especialidad incluidos

### Requirement: Cancelación de cita
El sistema SHALL permitir cancelar una cita `confirmed` a:
- el paciente dueño, con al menos `cancellation_min_hours` = 2 h de anticipación;
- el médico asignado, sin restricción de tiempo pero con `cancellation_reason` obligatorio;
- el admin, sin restricción de tiempo.

Una cita cancelada MUST liberar el slot y registrar `cancelled_by` y `cancelled_at`.

#### Scenario: Cancelación por el médico
- **WHEN** el médico asignado cancela una cita futura indicando un motivo
- **THEN** el estado pasa a `cancelled`, se registra `cancelled_by` y se notifica al paciente con el motivo

#### Scenario: Médico sin motivo
- **WHEN** el médico cancela sin enviar `cancellation_reason`
- **THEN** el sistema responde `422`

#### Scenario: Médico cancela cita ajena
- **WHEN** un médico intenta cancelar una cita de otro médico
- **THEN** el sistema responde `403`

#### Scenario: Cancelación a tiempo
- **WHEN** el paciente cancela con más de 2 h de anticipación
- **THEN** el estado pasa a `cancelled`, se registra `cancelled_at` y el slot vuelve a estar disponible

#### Scenario: Cancelación tardía
- **WHEN** el paciente cancela con menos de 2 h de anticipación
- **THEN** el sistema responde `422` con código `CANCELLATION_WINDOW_CLOSED`

#### Scenario: Cita no cancelable
- **WHEN** la cita está `cancelled`, `completed` o `no_show`
- **THEN** el sistema responde `422` con código `INVALID_STATUS_TRANSITION`

### Requirement: Reprogramación de cita
El sistema SHALL permitir reprogramar una cita `confirmed` a un nuevo slot del mismo médico
(o de otro médico de la misma especialidad). La validación del nuevo slot MUST ocurrir antes
de modificar la reserva, dentro de una única transacción.

#### Scenario: Reprogramación exitosa
- **WHEN** el paciente elige un nuevo slot libre y válido
- **THEN** la cita actualiza su horario, el slot anterior queda libre y se registra notificación

#### Scenario: Nuevo slot no disponible
- **WHEN** el nuevo slot está ocupado o es inválido
- **THEN** el sistema responde `409`/`422` y la cita original permanece sin cambios

#### Scenario: Reprogramación tardía del paciente
- **WHEN** el paciente intenta reprogramar con menos de `cancellation_min_hours` (2 h) de anticipación
- **THEN** el sistema responde `422` con código `CANCELLATION_WINDOW_CLOSED`

#### Scenario: Trazabilidad
- **WHEN** una cita se reprograma con éxito
- **THEN** se guarda el horario anterior en `previous_starts_at` y se incrementa `reschedule_count`

### Requirement: Cambio de estado por el médico
El sistema SHALL permitir al médico dueño (o admin) marcar una cita pasada `confirmed` como
`completed` o `no_show`.

#### Scenario: Marcar atendida
- **WHEN** el médico marca como `completed` una cita cuyo horario ya inició
- **THEN** el estado se actualiza y responde `200`

#### Scenario: Marcar cita futura
- **WHEN** el médico intenta marcar una cita que aún no comienza
- **THEN** el sistema responde `422`
