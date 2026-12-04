# Design: add-multitenancy

## Context

MediTurno ya cuenta con un monolito modular en Laravel 13 + PostgreSQL 16 + SPA React 18 completamente probado (81 tests PHPUnit + 24 tests Vitest). El objetivo es introducir multi-tenancy **sin reescribir el dominio ni romper la simplicidad operativa** (un solo despliegue, una sola base de datos, un solo pipeline de migraciones), garantizando **cero fugas de datos entre clínicas** (aislamiento estricto).

## Goals / Non-Goals

**Goals**
- Soportar múltiples clínicas independientes (`tenants`) sobre la misma instancia de aplicación y base de datos PostgreSQL.
- Garantizar aislamiento de datos en **doble capa** (aplicación con Eloquent Global Scope fail-closed + base de datos con índices compuestos y PostgreSQL RLS).
- Permitir reglas de negocio y branding propios por clínica (zona horaria, ventana de cancelación, días máximos de reserva, solapamiento de paciente, nombre/colores).
- Preservar la protección transaccional ante concurrencia (`lockForUpdate` + índice único parcial) acotada por tenant.
- Verificar el aislamiento con tests automatizados PHPUnit de fuga cruzada (cross-tenant).

**Non-Goals**
- Base de datos física por tenant (database-per-tenant) ni sharding geográfico.
- Facturación, suscripciones o pasarelas de pago SaaS.
- Dominios personalizados con aprovisionamiento automático de certificados TLS (solo subdominios `{slug}.<base-domain>` y header `X-Tenant-Slug`).
- Usuarios compartidos que pertenezcan simultáneamente a múltiples clínicas con una sola cuenta (cada clínica mantiene su propio espacio de usuarios; un mismo email puede registrarse de forma independiente en distintas clínicas).

## Decisions

### M1. Estrategia de almacenamiento: Shared Database + Shared Schema (`tenant_id`) + PostgreSQL RLS
- Todas las tablas de dominio comparten esquema e incorporan la columna `tenant_id BIGINT REFERENCES tenants(id)`.
- **Comparativa de alternativas:**
  - *Database-per-tenant:* máximo aislamiento físico, pero multiplica pools de conexiones, tiempos de migración (`N` bases) y complejidad en Docker/CI. Descartada para el tamaño y alcance del proyecto.
  - *Schema-per-tenant (schemas de PostgreSQL):* mantiene una sola BD, pero complica migraciones, backups selectivos y caché de planes en PostgreSQL. Descartada.
  - *Shared schema + `tenant_id` + RLS (elegida):* una sola migración, un solo pool de conexiones, bajo overhead de latencia y defensa en profundidad activando Row-Level Security en PostgreSQL.

### M2. Resolución de Tenant por Request (`ResolveTenant`)
- Orden de resolución:
  1. Header `X-Tenant-Slug` (prioritario para desarrollo local, pruebas automatizadas, Postman y despliegues sin wildcard DNS).
  2. Subdominio del `Host` (`clinica-norte.mediturno.com` → `slug = clinica-norte`), ignorando subdominios reservados (`www`, `api`, `admin`, `central`, `localhost`).
- El middleware `ResolveTenant` resuelve el `Tenant` (cacheable por `slug`), lo guarda en un singleton `TenantContext` en el contenedor de Laravel y ejecuta `SET LOCAL app.current_tenant_id = '<id>'` dentro de las transacciones/conexiones cuando RLS está activo.
- Errores estandarizados:
  - Sin tenant en ruta tenant-scoped → `400` (`TENANT_REQUIRED`).
  - Slug inexistente → `404` (`TENANT_NOT_FOUND`).
  - Tenant suspendido (`status = suspended`) → `403` (`TENANT_SUSPENDED`).

### M3. Aislamiento Fail-Closed en Eloquent (`BelongsToTenant`)
- Todos los modelos de dominio (`Patient`, `Doctor`, `Specialty`, `Schedule`, `BlockedSlot`, `Appointment`, `Notification`) y `User` (cuando no es `super_admin`) usan el trait `BelongsToTenant`:
  - **Global Scope (`TenantScope`):** agrega automáticamente `WHERE <table>.tenant_id = TenantContext::id()`.
  - **Fail-closed:** si se consulta un modelo tenant-scoped sin un `TenantContext` activo (y sin llamar explícitamente a `::withoutTenantScope()`), lanza `MissingTenantContextException` para impedir consultas globales accidentales.
  - **Auto-asignación:** en el evento `creating`, asigna `tenant_id = TenantContext::id()` si no fue provisto y rechaza cualquier intento de escribir un `tenant_id` distinto al activo.
  - **Route Model Binding seguro:** al intentar acceder a `/appointments/{id}` de otro tenant, el Global Scope impide encontrar la fila y Laravel responde `404` sin revelar la existencia del ID.

### M4. Coexistencia de `super_admin` y rutas centrales
- `Role` agrega el caso `SuperAdmin = 'super_admin'`.
- `users.tenant_id` es `NULL` **exclusivamente** cuando `role = 'super_admin'`, garantizado por CHECK constraint en PostgreSQL:
  `CHECK ((role = 'super_admin' AND tenant_id IS NULL) OR (role <> 'super_admin' AND tenant_id IS NOT NULL))`.
- Rutas separadas en `routes/api.php`:
  - `/api/v1/central/*`: sin `ResolveTenant`, protegidas con `auth:sanctum` y `role:super_admin`.
  - `/api/v1/*` (catálogo, auth de clínica, agendas, citas, admin de clínica, notificaciones): envueltas en `ResolveTenant` (y `EnsureTenantMatch` tras `auth:sanctum`).

### M5. Protección contra uso cruzado de tokens (`EnsureTenantMatch`)
- Un token Sanctum emitido para un usuario del Tenant A nunca puede utilizarse enviando `X-Tenant-Slug: tenant-b`.
- El middleware `EnsureTenantMatch` se ejecuta después de `auth:sanctum` y verifica `$request->user()->tenant_id === $tenantContext->id()`. Si difieren, responde `403` con código `TENANT_MISMATCH`.

### M6. Reconstrucción de restricciones únicas e integridad en PostgreSQL
- Todas las restricciones únicas pasan a incluir `tenant_id`:
  - `users`: `UNIQUE (tenant_id, lower(email)) WHERE tenant_id IS NOT NULL` y `UNIQUE (lower(email)) WHERE tenant_id IS NULL`.
  - `specialties`: `UNIQUE (tenant_id, lower(name))`.
  - `patients`: `UNIQUE (tenant_id, document_number)`.
  - `doctors`: `UNIQUE (tenant_id, license_number)`.
  - `appointments`: `CREATE UNIQUE INDEX appointments_tenant_doctor_slot_unique ON appointments (tenant_id, doctor_id, starts_at) WHERE status = 'confirmed';`
- `doctor_specialty`: agrega `tenant_id` con índices compuestos para impedir asociar un médico de una clínica con una especialidad de otra.

### M7. Configuración y reglas de negocio por Tenant (`TenantSettingsResolver`)
- Tabla `tenants`: `id`, `name`, `slug` (único, lowercase), `status` (`active` | `suspended`), `timezone` (default `America/Guayaquil`), `settings` (`jsonb`), `timestamps`.
- Estructura de `settings`:
  ```json
  {
    "cancellation_min_hours": 2,
    "booking_max_days_ahead": 60,
    "allow_patient_overlap": false,
    "slot_minutes": [15, 20, 30, 45, 60],
    "branding": {
      "primary_color": "#696cff",
      "logo_url": null
    }
  }
  ```
- `TenantSettingsResolver` lee primero del `TenantContext` activo y hace fallback a `config('mediturno.*')`, eliminando lecturas globales directas en servicios y resources.

### M8. Estrategia de Frontend Multi-Tenant
- `TenantProvider` resuelve el slug al iniciar (subdominio del navegador o `localStorage` en entorno local) y consulta `GET /api/v1/tenant` para cargar nombre, zona horaria y branding.
- El cliente Axios (`src/api/client.js`) inyecta `X-Tenant-Slug` en cada petición tenant-scoped (y lo omite en rutas `/central/*`).
- El token se almacena bajo clave aislada `mediturno.token.<slug>` (y `mediturno.token.central` para `super_admin`). Al cambiar de clínica se limpia `QueryClient` para evitar mostrar datos cacheados de otro tenant.

## Data Model (Delta)

```mermaid
erDiagram
    tenants ||--o{ users : owns
    tenants ||--o{ patients : owns
    tenants ||--o{ doctors : owns
    tenants ||--o{ specialties : owns
    tenants ||--o{ schedules : owns
    tenants ||--o{ blocked_slots : owns
    tenants ||--o{ appointments : owns
    tenants ||--o{ notifications : owns

    tenants {
        bigint id PK
        string name
        string slug UK
        string status
        string timezone
        jsonb settings
    }
```

## Migration & Backfill Plan

1. Crear tabla `tenants` e insertar un tenant por defecto (`slug = 'default'`, `name = 'Clínica MediTurno'`).
2. Agregar columna `tenant_id` nullable a las 9 tablas existentes.
3. Backfill: asignar `tenant_id = default.id` a todas las filas existentes (excepto `super_admin`).
4. Aplicar `NOT NULL` (excepto `users.tenant_id` regulado por CHECK), crear llaves foráneas, índices compuestos y reemplazar los índices únicos globales por índices por tenant.
5. Activar políticas RLS en PostgreSQL (con rol de aplicación no-superuser en producción y bypass controlado para migraciones/central).

## Risks / Trade-offs

- **Riesgo de fuga por consultas raw (`DB::table`):** el Global Scope de Eloquent no cubre `DB::table(...)`. Mitigación: prohibir `DB::table` en código de aplicación, usar RLS en PostgreSQL como segunda línea de defensa y cubrir con tests de aislamiento cross-tenant.
- **Estado de `TenantContext` en procesos persistentes (Octane / pruebas PHPUnit):** un singleton puede conservar el tenant anterior entre requests en tests. Mitigación: limpiar `TenantContext` en middleware `terminate()` y al inicio de cada request.
- **Complejidad de desarrollo local sin wildcard DNS:** en `localhost` no siempre hay subdominios configurados. Mitigación: soportar `X-Tenant-Slug` como mecanismo oficial junto al subdominio y proveer un selector de clínica en la UI local.
