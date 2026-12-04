## ADDED Requirements

### Requirement: Resolución de tenant por request
El sistema SHALL identificar la clínica activa (`Tenant`) en toda petición a rutas tenant-scoped mediante el header `X-Tenant-Slug` o el subdominio del `Host`, cargando el tenant en `TenantContext` antes de ejecutar controladores o autenticación.

#### Scenario: Resolución exitosa por header `X-Tenant-Slug`
- **WHEN** un cliente envía `GET /api/v1/specialties` con `X-Tenant-Slug: clinica-norte` y existe un tenant activo con ese slug
- **THEN** el sistema establece `clinica-norte` en `TenantContext`
- **AND** devuelve únicamente las especialidades pertenecientes a `clinica-norte`

#### Scenario: Resolución exitosa por subdominio
- **WHEN** un cliente realiza una petición a `https://clinica-sur.mediturno.com/api/v1/specialties` sin header `X-Tenant-Slug`
- **THEN** el sistema extrae el slug `clinica-sur` del `Host` y establece ese tenant en `TenantContext`

#### Scenario: Tenant ausente, inexistente o suspendido
- **WHEN** se accede a una ruta tenant-scoped sin identificador de tenant
- **THEN** el sistema responde `400` con código `TENANT_REQUIRED`
- **WHEN** el slug no corresponde a ningún tenant registrado
- **THEN** el sistema responde `404` con código `TENANT_NOT_FOUND`
- **WHEN** el tenant existe pero tiene estado `suspended`
- **THEN** el sistema responde `403` con código `TENANT_SUSPENDED`

### Requirement: Aislamiento estricto de datos entre tenants
El sistema MUST garantizar que ningún modelo tenant-scoped (`User`, `Patient`, `Doctor`, `Specialty`, `Schedule`, `BlockedSlot`, `Appointment`, `Notification`) pueda leer, crear, modificar o eliminar registros de otro tenant.

#### Scenario: Intento de acceso a recurso de otro tenant por ID
- **WHEN** un usuario autenticado del Tenant A solicita `GET /api/v1/appointments/{id}` con un `{id}` perteneciente al Tenant B
- **THEN** el Global Scope de Eloquent y/o RLS filtran el registro
- **AND** el sistema responde `404` sin revelar la existencia del recurso

#### Scenario: Consulta fail-closed sin contexto de tenant
- **WHEN** un servicio consulta un modelo con `BelongsToTenant` sin `TenantContext` activo y sin `withoutTenantScope()`
- **THEN** el sistema lanza `MissingTenantContextException` y aborta la operación

#### Scenario: Auto-asignación de `tenant_id` al crear registros
- **WHEN** se crea una entidad de dominio dentro del contexto del Tenant A
- **THEN** el sistema asigna automáticamente `tenant_id = Tenant A`
- **AND** rechaza cualquier intento explícito de persistir un `tenant_id` diferente

### Requirement: Configuración y branding público por tenant
El sistema SHALL exponer `GET /api/v1/tenant` (público, tenant-scoped) devolviendo nombre, slug, zona horaria y configuración pública de branding de la clínica activa.

#### Scenario: Consulta de metadatos de la clínica activa
- **WHEN** el frontend solicita `GET /api/v1/tenant` con `X-Tenant-Slug: clinica-norte`
- **THEN** el sistema responde `200` con `id`, `name`, `slug`, `timezone` y `branding` (`primary_color`, `logo_url`)
