## ADDED Requirements

### Requirement: Registro de pacientes
El sistema SHALL permitir el registro público de usuarios con rol `patient`, creando el
registro en `users` y su perfil en `patients` dentro de una misma transacción.

#### Scenario: Registro exitoso
- **WHEN** un visitante envía nombre, email único, contraseña (mín. 8 caracteres, confirmada), documento y teléfono
- **THEN** el sistema crea el usuario con rol `patient` y su perfil
- **AND** responde `201` con el usuario y un token de acceso

#### Scenario: Email duplicado
- **WHEN** el email ya existe
- **THEN** el sistema responde `422` con el error en el campo `email`

### Requirement: Inicio y cierre de sesión
El sistema SHALL autenticar con email y contraseña emitiendo un token Sanctum, y SHALL
revocar el token actual al cerrar sesión.

#### Scenario: Credenciales válidas
- **WHEN** un usuario activo envía credenciales correctas a `POST /auth/login`
- **THEN** el sistema responde `200` con el token y los datos del usuario incluyendo su `role`

#### Scenario: Credenciales inválidas o usuario inactivo
- **WHEN** las credenciales son incorrectas o el usuario está desactivado
- **THEN** el sistema responde `401` (o `403` si está inactivo) sin emitir token

#### Scenario: Logout
- **WHEN** un usuario autenticado llama `POST /auth/logout`
- **THEN** el token actual queda revocado y peticiones posteriores con él reciben `401`

### Requirement: Perfil propio
El sistema SHALL permitir a cualquier usuario autenticado consultar y actualizar sus datos
básicos mediante `GET/PUT /me`, sin permitir cambiar su propio rol.

#### Scenario: Intento de escalar rol
- **WHEN** un paciente envía `role: admin` en `PUT /me`
- **THEN** el campo es ignorado y el rol permanece `patient`

### Requirement: Control de acceso por rol
El sistema MUST proteger las rutas con middleware de autenticación y de rol, y MUST aplicar
Policies para verificar la propiedad de recursos.

#### Scenario: Sin token
- **WHEN** se accede a una ruta protegida sin token
- **THEN** el sistema responde `401`

#### Scenario: Rol no autorizado
- **WHEN** un paciente accede a `/admin/dashboard`
- **THEN** el sistema responde `403`

#### Scenario: Recurso ajeno
- **WHEN** un paciente consulta una cita de otro paciente
- **THEN** el sistema responde `403`
