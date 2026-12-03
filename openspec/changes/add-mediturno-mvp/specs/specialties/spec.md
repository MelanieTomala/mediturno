## ADDED Requirements

### Requirement: Catálogo de especialidades
El sistema SHALL exponer públicamente el listado de especialidades activas y el detalle de cada una.

#### Scenario: Listado público
- **WHEN** cualquier visitante llama `GET /specialties`
- **THEN** recibe solo las especialidades con `is_active = true`, ordenadas por nombre

#### Scenario: Listado administrativo
- **WHEN** un admin llama `GET /specialties?include_inactive=1`
- **THEN** recibe también las especialidades inactivas

### Requirement: Gestión de especialidades
El sistema SHALL permitir al administrador crear, actualizar y desactivar especialidades.
El nombre MUST ser único (sin distinguir mayúsculas).

#### Scenario: Crear especialidad
- **WHEN** un admin envía un nombre único y descripción
- **THEN** el sistema crea la especialidad activa y responde `201`

#### Scenario: Nombre duplicado
- **WHEN** el nombre ya existe
- **THEN** el sistema responde `422`

#### Scenario: Usuario no admin
- **WHEN** un médico o paciente intenta crear o editar
- **THEN** el sistema responde `403`

### Requirement: Desactivación sin pérdida de historial
El sistema SHALL desactivar (no eliminar) especialidades. Una especialidad inactiva MUST NOT
aceptar nuevas reservas, pero sus citas existentes se conservan.

#### Scenario: Reserva en especialidad inactiva
- **WHEN** un paciente intenta reservar con una especialidad desactivada
- **THEN** el sistema responde `422` indicando que la especialidad no está disponible
