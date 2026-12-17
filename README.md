# MediTurno

Aplicación web multi-tenant (modelo **Marketplace Multi-Tenant Unificado** con login único) para la gestión y reserva de citas médicas, orquestada y endurecida con Docker Compose, PostgreSQL 16 y Redis 7.

## Stack

- **Backend:** Laravel 13 (PHP 8.4), Laravel Sanctum, Laravel Queues sobre Redis (`phpredis`) (`backend/`)
- **Frontend:** React 18, Vite, Nginx unprivileged (`frontend/`)
- **Base de datos:** PostgreSQL 16 (`America/Guayaquil`, red interna privada)
- **Caché y colas:** Redis 7 (AOF persistente + autenticación por contraseña, red interna privada)
- **Orquestación:** Docker Compose endurecido (`compose.yaml`, multi-stage builds sin `root`, healthchecks y reinicio automático)
- **Pruebas:** PHPUnit (104 tests, 865 assertions), Laravel Pint, Vitest + RTL + MSW (31 tests), ESLint y Prettier

## Arquitectura de Red y Puertos

```mermaid
flowchart LR
    Host["Máquina Anfitriona / Cliente"] -->|HTTP :5173| Frontend["frontend (nginx-unprivileged :8080)\nnon-root"]
    Host -->|HTTP :8080| API["api (PHP 8.4 :8080)\nUSER appuser (uid 1000)"]

    subgraph Internal["Red privada: mediturno_internal (driver: bridge)"]
        Frontend
        API -->|DNS db:5432| DB[("db — PostgreSQL 16\nexpose 5432 (sin ports al host)")]
        API -->|DNS redis:6379| Redis[("redis — Redis 7\nexpose 6379 (sin ports al host)")]
        Worker["worker (queue:work redis)\nUSER appuser (uid 1000)"] -->|DNS db:5432| DB
        Worker -->|DNS redis:6379| Redis
        DB --- PGVol[("Volumen: postgres_data")]
        Redis --- RVol[("Volumen: redis_data")]
    end
```

## Resumen de Endurecimiento (Antes vs. Después)

| Aspecto | Antes (Desarrollo U3) | Después (Endurecido U4) |
|---------|-----------------------|-------------------------|
| Orquestación | `docker-compose.yml` con credenciales hardcodeadas y bind mounts | `compose.yaml` con `env_file: .env`, sin bind mounts de código y red `bridge` privada |
| Imagen Backend (`api`/`worker`) | 1 etapa, `composer install` con dev deps, **`root`**, **994 MB** | Multi-stage (`builder` + `runtime`), `--no-dev`, `USER appuser` (uid 1000), **254 MB (-74.4%)** |
| Imagen Frontend | 1 etapa `node:22-alpine` + `node_modules`, **551 MB** | Multi-stage (`node` → `nginx-unprivileged`), **74.4 MB (-86.5%)** |
| Puertos de datos | PostgreSQL expuesto en `55432:5432` | PostgreSQL (`5432`) y Redis (`6379`) cerrados al host (`expose:` únicamente) |
| Procesamiento asíncrono | `QUEUE_CONNECTION=sync` sin Redis | `redis` + `worker` (`php artisan queue:work redis`) procesando `SendAppointmentNotificationJob` |
| Resiliencia | Sin `restart:` ni healthcheck en Redis | `healthcheck` en `db`, `redis` y `api`; `depends_on: service_healthy`; `restart: unless-stopped` |

## Despliegue en Máquina Limpia

Requisitos: Docker Engine / Docker Desktop con Docker Compose v2.

```bash
# 1. Clonar el repositorio
git clone https://github.com/MelanieTomala/mediturno.git
cd mediturno

# 2. Crear archivo de variables de entorno desde la plantilla (sin secretos reales en Git)
cp .env.example .env
# (En producción, reemplazar APP_KEY, POSTGRES_PASSWORD y REDIS_PASSWORD en .env)

# 3. Construir imágenes multi-etapa y levantar la arquitectura endurecida
docker compose up -d --build

# 4. (Opcional) Cargar datos de demostración (2 clínicas, 25 médicos, 50 pacientes, 230 citas)
docker compose exec api php artisan db:seed --force
```

Servicios expuestos al host:
- **Frontend:** http://localhost:5173
- **API Backend (Healthcheck):** http://localhost:8080/api/v1/health

Para detener conservando los volúmenes nombrados (`postgres_data` y `redis_data`):

```bash
docker compose down
```

## Comandos de Verificación (Diagnóstico en Vivo)

```bash
# Estado healthy y verificación de ausencia de puertos host en db y redis
docker compose ps

# Logs en vivo del worker de colas Redis
docker compose logs -f worker

# Consumo de CPU y memoria por contenedor
docker compose stats --no-stream

# Verificar ejecución non-root en API y Worker (debe retornar appuser / uid=1000)
docker compose exec api sh -c "whoami && id"
docker compose exec worker sh -c "whoami && id"

# Verificar persistencia tras destruir y recrear contenedores
docker compose down && docker compose up -d
```

## Cuentas de Demostración

Disponibles tras ejecutar `docker compose exec api php artisan db:seed --force` (contraseña para todas: `password`, inicio de sesión único en http://localhost:5173/login):

| Rol | Clínica | Correo | Contraseña |
|-----|---------|--------|------------|
| Super Admin | Plataforma (global) | `superadmin@mediturno.test` | `password` |
| Administrador | Clínica MediTurno Norte | `admin@mediturno.test` | `password` |
| Administrador | Clínica MediTurno Sur | `admin@clinicasur.test` | `password` |
| Médico | Clínica MediTurno Norte | `doctor@mediturno.test` | `password` |
| Paciente | Global (todas las clínicas) | `patient@mediturno.test` | `password` |

## Estructura

```text
.
├── backend/            # API REST en Laravel (arquitectura monolítica modular)
├── frontend/           # SPA en React 18 + Vite
├── docker/             # Dockerfiles multi-etapa, entrypoint, nginx.conf e init SQL
├── docs/               # Requisitos, casos de uso, modelo de datos y contrato de API
├── openspec/           # Especificaciones OpenSpec (MVP y Multi-Tenancy)
├── compose.yaml        # Orquestación endurecida (db, redis, api, worker, frontend)
├── .env.example        # Plantilla de variables de entorno sin secretos
├── .dockerignore
└── README.md
```

## Documentación Adicional

- [README del backend](backend/README.md)
- [README del frontend](frontend/README.md)
- [Requisitos y reglas de negocio](docs/requirements.md)
- [Casos de uso](docs/use-cases.md)
- [Modelo de datos](docs/database.md)
- [Contrato de API v1](docs/api.md)
- [Especificaciones OpenSpec](openspec/changes/)
