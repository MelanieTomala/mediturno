## MODIFIED Requirements

### Requirement: Login único e identidad unificada
El sistema SHALL proveer un único endpoint `POST /api/v1/auth/login` para todos los roles (`patient`, `doctor`, `admin`, `super_admin`) sin requerir identificador de clínica, con `email` único global.

#### Scenario: Login unificado para cualquier rol
- **WHEN** un `patient`, `doctor`, `admin` o `super_admin` activo envía credenciales válidas a `POST /api/v1/auth/login`
- **THEN** el sistema responde `200` con el token Sanctum, `user.role` y `user.tenant` (no nulo para `admin`/`doctor`, nulo para `patient`/`super_admin`)

#### Scenario: Bloqueo de login a staff de clínica suspendida
- **WHEN** un `admin` o `doctor` perteneciente a una clínica `suspended` intenta iniciar sesión en `POST /api/v1/auth/login`
- **THEN** el sistema responde `403` con código `TENANT_SUSPENDED` sin emitir token

### Requirement: Registro global de pacientes
El sistema SHALL permitir el registro público de pacientes (`POST /api/v1/auth/register`) sin seleccionar clínica, creando una cuenta global (`users.tenant_id = NULL`, `patients.tenant_id = NULL`) con `email` y `document_number` únicos globales.

#### Scenario: Registro global exitoso
- **WHEN** un visitante envía datos válidos a `POST /api/v1/auth/register` sin header de tenant
- **THEN** el sistema crea el usuario `patient` y su perfil global y responde `201` con token y usuario
