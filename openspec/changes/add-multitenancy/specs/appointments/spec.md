## MODIFIED Requirements

### Requirement: Reserva transparente deduciendo la clínica desde el médico
El sistema SHALL permitir a un paciente global consultar disponibilidad y reservar citas en cualquier clínica activa sin seleccionar tenant manualmente, deduciendo `tenant_id` automáticamente del `doctor_id` elegido.

#### Scenario: Paciente reserva en dos clínicas distintas con la misma cuenta
- **WHEN** un paciente global envía `POST /api/v1/appointments` para un médico de `clinica-norte` y luego otro `POST /api/v1/appointments` (en distinto horario) para un médico de `clinica-sur`
- **THEN** el sistema deduce el `tenant_id` de cada médico, aplica las reglas de cada clínica y persiste ambas citas con su respectivo `tenant_id`
- **AND** `GET /api/v1/appointments` del paciente devuelve ambas citas consolidadas incluyendo el dato `tenant` (`id`, `name`, `slug`)

#### Scenario: Intento de reservar en clínica suspendida
- **WHEN** un paciente intenta consultar disponibilidad o reservar con un médico cuya clínica está `suspended`
- **THEN** el sistema rechaza la operación con `403 TENANT_SUSPENDED`

#### Scenario: Solapamiento global del paciente entre clínicas
- **WHEN** un paciente intenta reservar un horario en `clinica-sur` que se solapa con una cita confirmada suya en `clinica-norte` (con `allow_patient_overlap = false`)
- **THEN** el sistema responde `409 PATIENT_OVERLAP`

### Requirement: Reglas de cancelación y reprogramación aplicadas según la clínica de la cita
El sistema SHALL resolver `timezone`, `cancellation_min_hours` y `booking_max_days_ahead` desde la clínica a la que pertenece la cita o el médico objetivo.

#### Scenario: Ventana de cancelación diferenciada por clínica para un mismo paciente
- **WHEN** un paciente tiene una cita en `clinica-norte` (`cancellation_min_hours = 2`) y otra en `clinica-sur` (`cancellation_min_hours = 4`), ambas a 3 horas de iniciar
- **THEN** cancelar la cita de `clinica-norte` responde `200`
- **AND** cancelar la cita de `clinica-sur` responde `422 CANCELLATION_WINDOW_CLOSED`
