## ADDED Requirements

### Requirement: Indicadores generales
El sistema SHALL exponer al administrador indicadores agregados: total de pacientes, médicos
activos, especialidades activas, citas del día, citas por estado en un rango de fechas.

#### Scenario: Consultar dashboard
- **WHEN** un admin llama `GET /admin/dashboard?from=2026-12-01&to=2026-12-31`
- **THEN** recibe los indicadores calculados con consultas agregadas (sin cargar colecciones completas)

### Requirement: Gestión de usuarios
El sistema SHALL permitir al administrador listar, buscar, crear, editar y activar/desactivar
usuarios de cualquier rol. Un admin MUST NOT desactivarse a sí mismo.

#### Scenario: Desactivar usuario
- **WHEN** un admin desactiva a un paciente
- **THEN** sus tokens se revocan y no puede iniciar sesión

#### Scenario: Autodesactivación
- **WHEN** un admin intenta desactivar su propia cuenta
- **THEN** el sistema responde `422`

### Requirement: Ocupación de agendas
El sistema SHALL calcular la ocupación por médico en un rango de fechas como
citas confirmadas+completadas / slots totales de su agenda.

#### Scenario: Reporte de ocupación
- **WHEN** un admin llama `GET /admin/occupancy?from=...&to=...`
- **THEN** recibe por médico: slots totales, slots ocupados y porcentaje de ocupación

### Requirement: Administración de citas
El sistema SHALL permitir al administrador listar todas las citas con filtros (médico,
paciente, especialidad, estado, fecha) y ejecutar cancelación o reprogramación en nombre de un paciente.

#### Scenario: Cancelación administrativa
- **WHEN** un admin cancela una cita a menos de 2 h
- **THEN** la cancelación se permite y queda registrada
