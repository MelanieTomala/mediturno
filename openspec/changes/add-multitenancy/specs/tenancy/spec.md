## ADDED Requirements

### Requirement: Modelo Marketplace Multi-Tenant con resolución automática
El sistema SHALL operar como un marketplace unificado donde el catálogo público muestra la oferta de todas las clínicas activas por defecto (con filtro opcional por clínica vía `?tenant_slug=`, `?tenant_id=`, header `X-Tenant-Slug` o subdominio), y donde las operaciones autenticadas resuelven el tenant automáticamente desde la cuenta (`admin`/`doctor`) o desde el recurso objetivo (`doctor`/`appointment`) para pacientes.

#### Scenario: Catálogo público unificado sin header de tenant
- **WHEN** un visitante o paciente solicita `GET /api/v1/doctors` o `GET /api/v1/specialties` sin especificar clínica
- **THEN** el sistema responde `200` incluyendo únicamente médicos y especialidades pertenecientes a clínicas con `status = active`
- **AND** excluye automáticamente los recursos de clínicas con `status = suspended`

#### Scenario: Filtro opcional por clínica en el catálogo
- **WHEN** un visitante solicita `GET /api/v1/doctors?tenant_slug=clinica-norte` (o con `X-Tenant-Slug: clinica-norte`)
- **THEN** el sistema responde `200` únicamente con los médicos de `clinica-norte`
- **WHEN** solicita un slug inexistente o de una clínica suspendida
- **THEN** el sistema responde `404 TENANT_NOT_FOUND` o `403 TENANT_SUSPENDED`

#### Scenario: Resolución automática del tenant para `admin` y `doctor`
- **WHEN** un `admin` o `doctor` autenticado realiza una petición sin header `X-Tenant-Slug`
- **THEN** el sistema resuelve automáticamente su clínica a partir de `user.tenant_id` y establece `TenantContext`
- **AND** si su clínica está `suspended`, rechaza la petición con `403 TENANT_SUSPENDED`
- **AND** si envía un `X-Tenant-Slug` perteneciente a otra clínica, rechaza la petición con `403 TENANT_MISMATCH`

### Requirement: Aislamiento estricto entre clínicas hacia adentro
El sistema MUST garantizar que ningún `admin` o `doctor` pueda leer, crear, modificar o eliminar especialidades, médicos, horarios, bloqueos, citas o métricas de otra clínica.

#### Scenario: Intento de acceso cross-tenant por ID
- **WHEN** un `admin` o `doctor` de la Clínica A solicita `GET /api/v1/appointments/{id}` o `PUT /api/v1/doctors/{id}` con un `{id}` perteneciente a la Clínica B
- **THEN** el Global Scope fail-closed (`BelongsToTenant`) impide resolver el registro y el sistema responde `404`

#### Scenario: Consulta fail-closed sin contexto de tenant
- **WHEN** código interno consulta un modelo de clínica (`Doctor`, `Specialty`, `Schedule`, `BlockedSlot`, `Appointment`) sin `TenantContext` activo y sin `withoutTenantScope()`
- **THEN** el sistema lanza `MissingTenantContextException`

### Requirement: Directorio público de clínicas activas
El sistema SHALL exponer `GET /api/v1/tenants` (público) devolviendo las clínicas activas (`id`, `name`, `slug`, `timezone`, `branding`) para habilitar filtros opcionales en el marketplace.
