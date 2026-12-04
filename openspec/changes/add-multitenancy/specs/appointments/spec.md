## MODIFIED Requirements

### Requirement: Reglas de reserva y cancelación configurables por tenant
El sistema SHALL resolver `timezone`, `cancellation_min_hours`, `booking_max_days_ahead` y `allow_patient_overlap` desde la configuración del tenant activo (`TenantSettingsResolver`), con fallback a `config('mediturno.*')`.

#### Scenario: Ventana de cancelación diferenciada por clínica
- **WHEN** `clinica-norte` configura `cancellation_min_hours = 4` y `clinica-sur` mantiene `cancellation_min_hours = 2`
- **AND** un paciente de cada clínica intenta cancelar una cita que inicia en 3 horas
- **THEN** la cancelación en `clinica-norte` falla con `422` (`CANCELLATION_WINDOW_CLOSED`)
- **AND** la cancelación en `clinica-sur` se completa con `200`

### Requirement: Integridad y concurrencia acotadas por tenant
El sistema MUST garantizar la exclusividad de turnos confirmados mediante el índice único parcial `(tenant_id, doctor_id, starts_at) WHERE status = 'confirmed'` y validar que `doctor_id`, `specialty_id` y `patient_id` pertenezcan todos al tenant activo.

#### Scenario: Intento de reservar con médico o especialidad de otra clínica
- **WHEN** un paciente del Tenant A envía `POST /api/v1/appointments` referenciando un `doctor_id` o `specialty_id` perteneciente al Tenant B
- **THEN** la validación acotada por tenant rechaza la petición con `422` sin crear la cita

#### Scenario: Concurrencia independiente entre clínicas
- **WHEN** se reservan simultáneamente el mismo horario en dos clínicas distintas
- **THEN** el bloqueo `lockForUpdate()` y el índice único parcial operan de forma aislada por tenant sin interferencia mutua
