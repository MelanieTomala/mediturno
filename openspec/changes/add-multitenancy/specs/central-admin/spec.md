## ADDED Requirements

### Requirement: Administración central de tenants (`super_admin`)
El sistema SHALL exponer endpoints centrales bajo `/api/v1/central/*` accesibles exclusivamente por usuarios con rol `super_admin` (`tenant_id IS NULL`) para aprovisionar, consultar, configurar y suspender clínicas.

#### Scenario: Alta atómica de un nuevo tenant con su administrador inicial
- **WHEN** un `super_admin` envía `POST /api/v1/central/tenants` con `name`, `slug` único, `timezone`, `settings` opcionales y datos del `admin` inicial (`name`, `email`, `password`)
- **THEN** el sistema crea en una sola transacción el `Tenant` activo y su primer `User` con rol `admin` asociado a ese `tenant_id`
- **AND** responde `201` con los datos del tenant creado

#### Scenario: Slug reservado o duplicado
- **WHEN** un `super_admin` intenta crear un tenant con un slug existente o reservado (`www`, `api`, `admin`, `central`)
- **THEN** el sistema responde `422` con error de validación en `slug`

#### Scenario: Suspender y reactivar un tenant
- **WHEN** un `super_admin` llama `PATCH /api/v1/central/tenants/{tenant}/suspend`
- **THEN** el tenant cambia a `status = suspended` y las peticiones posteriores hacia ese tenant reciben `403 TENANT_SUSPENDED`
- **WHEN** llama `PATCH /api/v1/central/tenants/{tenant}/activate`
- **THEN** el tenant vuelve a `status = active` y recupera el acceso normal

#### Scenario: Actualización de reglas y branding del tenant
- **WHEN** un `super_admin` envía `PUT /api/v1/central/tenants/{tenant}` modificando `timezone` o `settings` (`cancellation_min_hours`, `booking_max_days_ahead`, `allow_patient_overlap`, `branding`)
- **THEN** el sistema valida los rangos permitidos, persiste los cambios y responde `200`

#### Scenario: Bloqueo de acceso a roles de clínica
- **WHEN** un `admin`, `doctor` o `patient` de cualquier clínica intenta acceder a `/api/v1/central/tenants`
- **THEN** el sistema responde `403`
