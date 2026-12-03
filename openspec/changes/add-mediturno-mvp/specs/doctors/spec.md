## ADDED Requirements

### Requirement: Registro de médicos
El sistema SHALL permitir al administrador registrar médicos creando un usuario con rol
`doctor` y su perfil profesional (número de licencia único, teléfono, biografía) en una transacción.

#### Scenario: Alta de médico
- **WHEN** un admin envía datos válidos y al menos una especialidad activa
- **THEN** el sistema crea usuario + perfil, asocia las especialidades y responde `201`

#### Scenario: Licencia duplicada
- **WHEN** el `license_number` ya existe
- **THEN** el sistema responde `422`

### Requirement: Asociación con especialidades
El sistema SHALL soportar relación muchos-a-muchos entre médicos y especialidades.
Un médico activo MUST tener al menos una especialidad.

#### Scenario: Actualizar especialidades
- **WHEN** un admin actualiza la lista de especialidades de un médico
- **THEN** el sistema sincroniza la tabla `doctor_specialty`

#### Scenario: Lista vacía
- **WHEN** se intenta dejar a un médico activo sin especialidades
- **THEN** el sistema responde `422`

### Requirement: Consulta de médicos
El sistema SHALL listar médicos activos con filtro opcional por especialidad, incluyendo sus
especialidades, sin exponer datos sensibles.

#### Scenario: Filtro por especialidad
- **WHEN** se llama `GET /doctors?specialty_id=3`
- **THEN** se devuelven solo médicos activos asociados a esa especialidad, paginados

#### Scenario: Sin consultas N+1
- **WHEN** se listan médicos con sus especialidades
- **THEN** la consulta usa eager loading y selecciona solo los campos necesarios

### Requirement: Actualización de perfil profesional
El sistema SHALL permitir al admin actualizar cualquier médico y al médico actualizar su propio
teléfono y biografía.

#### Scenario: Médico edita otro médico
- **WHEN** un médico intenta editar el perfil de otro médico
- **THEN** el sistema responde `403`
