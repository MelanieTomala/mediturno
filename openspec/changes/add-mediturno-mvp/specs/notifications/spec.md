## ADDED Requirements

### Requirement: Registro interno de notificaciones
El sistema SHALL registrar una notificación en la tabla `notifications` para el paciente y el
médico involucrados cuando una cita se crea, cancela, reprograma o cambia de estado.
No se usan proveedores externos (envío simulado).

#### Scenario: Notificación por reserva
- **WHEN** se confirma una nueva cita
- **THEN** se crean notificaciones `appointment.confirmed` para paciente y médico con los datos de la cita

#### Scenario: Fallo no bloqueante
- **WHEN** falla el registro de una notificación
- **THEN** la operación de cita NO se revierte y el error queda en el log

### Requirement: Consulta de notificaciones
El sistema SHALL permitir a cada usuario listar sus notificaciones (más recientes primero),
ver el conteo de no leídas y marcarlas como leídas.

#### Scenario: Marcar como leída
- **WHEN** un usuario llama `PATCH /notifications/{id}/read` sobre una notificación propia
- **THEN** se registra `read_at`

#### Scenario: Notificación ajena
- **WHEN** intenta marcar una notificación de otro usuario
- **THEN** el sistema responde `403`
