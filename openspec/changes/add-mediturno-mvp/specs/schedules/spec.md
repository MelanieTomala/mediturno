## ADDED Requirements

### Requirement: Agenda semanal del médico
El sistema SHALL permitir definir franjas de atención por día de la semana con hora de inicio,
hora de fin y duración de turno (15, 20, 30, 45 o 60 minutos). Solo el médico dueño o un admin
pueden gestionarlas.

#### Scenario: Crear franja válida
- **WHEN** un médico crea lunes 08:00–12:00 con turnos de 30 min
- **THEN** el sistema guarda la franja y responde `201`

#### Scenario: Franja solapada
- **WHEN** se crea una franja que se superpone con otra del mismo médico y día
- **THEN** el sistema responde `422`

#### Scenario: Rango inválido
- **WHEN** `start_time >= end_time` o la duración no está permitida
- **THEN** el sistema responde `422`

#### Scenario: Médico ajeno
- **WHEN** un médico intenta modificar la agenda de otro
- **THEN** el sistema responde `403`

### Requirement: Bloqueos de agenda
El sistema SHALL permitir registrar bloqueos puntuales (`blocked_slots`) con inicio, fin y motivo.
Los slots que se intersecten con un bloqueo MUST NOT aparecer como disponibles ni ser reservables.

#### Scenario: Bloqueo sobre citas existentes
- **WHEN** se crea un bloqueo que se superpone con citas `confirmed`
- **THEN** el sistema responde `409` listando las citas en conflicto (deben cancelarse primero)

### Requirement: Modificación segura de agenda
El sistema MUST NOT permitir eliminar o reducir una franja si deja fuera de jornada citas futuras confirmadas.

#### Scenario: Eliminar franja con citas futuras
- **WHEN** se elimina una franja que contiene citas futuras confirmadas
- **THEN** el sistema responde `409`
