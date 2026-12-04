## MODIFIED Requirements

### Requirement: Registro de pacientes
El sistema SHALL permitir el registro público de usuarios con rol `patient` **dentro del tenant activo**, validando unicidad de `email` y `document_number` acotada a `(tenant_id, lower(email))` y `(tenant_id, document_number)`.

#### Scenario: Mismo email registrado en dos clínicas distintas
- **WHEN** un visitante se registra con `ana@example.com` en `clinica-norte` y posteriormente con el mismo email en `clinica-sur`
- **THEN** ambos registros se crean de forma independiente con su propio `tenant_id` y responden `201`

#### Scenario: Email duplicado dentro de la misma clínica
- **WHEN** un visitante intenta registrarse con un email ya existente en el mismo tenant
- **THEN** el sistema responde `422` con error en el campo `email`

### Requirement: Control de acceso por rol y pertenencia al tenant
El sistema MUST validar en toda ruta autenticada tenant-scoped que el usuario autenticado pertenezca al tenant resuelto en el request (`EnsureTenantMatch`), además de las validaciones de rol y Policies.

#### Scenario: Uso de token del Tenant A contra el Tenant B
- **WHEN** un usuario autenticado con un token emitido para `clinica-norte` realiza una petición enviando `X-Tenant-Slug: clinica-sur`
- **THEN** el sistema rechaza la petición con `403` y código `TENANT_MISMATCH`

### Requirement: Inicio de sesión central para `super_admin`
El sistema SHALL exponer `POST /api/v1/central/auth/login` para autenticar exclusivamente usuarios con rol `super_admin` (`tenant_id IS NULL`) sin requerir encabezado ni subdominio de tenant.

#### Scenario: Login de `super_admin`
- **WHEN** un `super_admin` activo envía credenciales válidas a `POST /api/v1/central/auth/login`
- **THEN** el sistema responde `200` con el token Sanctum y `role: super_admin`

#### Scenario: Usuario de clínica intenta login central
- **WHEN** un usuario con `tenant_id` no nulo intenta autenticarse en `POST /api/v1/central/auth/login`
- **THEN** el sistema responde `403` sin emitir token
