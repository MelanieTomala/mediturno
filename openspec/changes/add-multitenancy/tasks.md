# Tasks — Multi-Tenancy (Índice y línea de tiempo)

Las tareas detalladas están separadas por capa:

- **Backend:** [`tasks-backend.md`](./tasks-backend.md) (MB0–MB7)
- **Frontend:** [`tasks-frontend.md`](./tasks-frontend.md) (MF0–MF5)

## Línea de tiempo combinada

| Orden | Backend | Frontend | Entregable |
|-------|---------|----------|------------|
| 1 | MB0 Diseño y contrato | — | Modelo `tenants`, RLS y contrato `/central/*` |
| 2 | MB1 Migraciones + backfill + RLS | — | Esquema multi-tenant con índices compuestos |
| 3 | MB2 `TenantContext`, `BelongsToTenant`, middlewares | MF0 Cliente HTTP + `X-Tenant-Slug` | Resolución y aislamiento por clínica |
| 4 | MB3 Auth por tenant + `super_admin` | MF1 `TenantProvider` + branding | Branding dinámico y aislamiento de sesión/caché |
| 5 | MB4 CRUD `/central/tenants` | MF2 Auth central · MF3 Panel `super_admin` | Alta, configuración y suspensión de clínicas |
| 6 | MB5 Servicios + `TenantSettingsResolver` + seeders | — | Reglas propias por clínica y 2 clínicas demo |
| 7 | MB6 Suite PHPUnit aislamiento/concurrencia · MB7 Cierre | MF4 Vitest multi-tenant · MF5 Cierre | Cero fugas cross-tenant verificadas |
| 8 | MB8 Marketplace Unificado (login único, paciente global) | MF6 Login único, catálogo unificado y branding automático | Experiencia unificada al paciente + aislamiento estricto |

```mermaid
flowchart LR
    MB0 --> MB1 --> MB2 --> MB3 --> MB4 --> MB5 --> MB6 --> MB7
    MB2 --> MF0 --> MF1
    MB3 --> MF2
    MB4 --> MF3
    MF1 --> MF4
    MF2 --> MF4
    MF3 --> MF4
    MB6 --> MF5
    MF4 --> MF5
```

## Definition of Done (global)

- [x] Aislamiento cross-tenant garantizado en doble capa (Global Scope fail-closed + PostgreSQL RLS) y probado con PHPUnit
- [x] Un token emitido para el Tenant A falla con `403 TENANT_MISMATCH` al usarse contra el Tenant B
- [x] Reglas configurables (`cancellation_min_hours`, `booking_max_days_ahead`, `allow_patient_overlap`, `timezone`) aplicadas por clínica
- [x] `super_admin` puede aprovisionar, configurar, suspender y reactivar clínicas desde `/central/tenants`
- [x] `php artisan test`, `./vendor/bin/pint --test`, `npm test`, `npm run lint` y `npm run build` en verde
- [x] `docs/database.md`, `docs/api.md`, `backend/README.md` y `frontend/README.md` actualizados
