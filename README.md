# MediTurno

Aplicación web multi-tenant para la gestión y reserva de citas médicas, con catálogo público, portal de pacientes, agenda médica, panel administrativo por clínica, panel central de plataforma y notificaciones.

## Stack

- **Frontend:** React 18, Vite, React Router, TanStack Query, Axios, React Hook Form + Zod (`frontend/`)
- **Backend:** Laravel 13 (PHP 8.4 + PHP-FPM + `phpredis`), API REST `/api/v1` + Laravel Sanctum (`backend/`)
- **Worker de colas:** Laravel Queue Worker (`php artisan queue:work redis`) ejecutado como servicio independiente sin privilegios
- **Caché y colas:** Redis 7 Alpine con persistencia AOF y autenticación por contraseña (`redis:7-alpine`, aislado en red interna)
- **Proxy inverso:** Nginx unprivileged (`nginxinc/nginx-unprivileged:1.27-alpine`) sirviendo la SPA y enrutando `/api/*` por FastCGI
- **Base de datos:** PostgreSQL 16 (`America/Guayaquil`, aislada en red interna Docker)
- **Orquestación:** Docker Compose (`compose.yaml` con servicios `db`, `redis`, `backend`, `worker`, `frontend`)
- **Pruebas:** PHPUnit y Vitest + React Testing Library + MSW

## Estructura

```text
.
├── backend/            # API REST en Laravel (arquitectura monolítica modular)
├── frontend/           # SPA en React 18 + Vite (público, paciente, médico, admin y central)
├── docker/             # Dockerfiles multi-stage, PHP-FPM, OPcache, Nginx y scripts de arranque
├── docs/               # Requisitos, casos de uso, modelo de datos y contrato de API
├── openspec/           # Especificaciones OpenSpec y listas de tareas
├── .dockerignore       # Exclusiones para builds limpios y livianos
├── .env.example        # Plantilla de variables de entorno (sin secretos reales)
├── compose.yaml        # Orquestación endurecida con 5 servicios, redes aisladas y volúmenes nombrados
└── README.md
```

## Diagrama de arquitectura de red y puertos

```mermaid
flowchart LR
    Host["Host / Cliente HTTP<br/>localhost:8080"] -->|":8080 -> :8080 (único puerto publicado)"| Frontend

    subgraph FN["frontend-net (bridge)"]
        Frontend["frontend<br/>Nginx unprivileged :8080<br/>(read_only)"]
        Backend["backend<br/>PHP-FPM 8.4 :9000<br/>(appuser / UID 1000)"]
    end

    Frontend -->|"FastCGI /api/* -> backend:9000"| Backend

    subgraph BN["backend-net (bridge, internal: true — sin salida ni puertos al host)"]
        Backend
        Worker["worker<br/>Laravel Queue Worker<br/>(appuser / UID 1000)"]
        DB[("db<br/>PostgreSQL 16 :5432<br/>vol: mediturno-pgdata")]
        Redis[("redis<br/>Redis 7 AOF :6379<br/>vol: mediturno-redisdata")]
    end

    Backend -->|"SQL (expose 5432)"| DB
    Backend -->|"Cache/Queue (expose 6379)"| Redis
    Worker -->|"SQL (expose 5432)"| DB
    Worker -->|"Jobs (expose 6379)"| Redis
```

## Auditoría y endurecimiento (Antes vs. Después)

| Dimensión | Estado inicial (Antes) | Arquitectura endurecida (Después) |
|-----------|------------------------|-----------------------------------|
| **Credenciales y secretos** | Variables dispersas o valores por defecto acoplados al entorno local. | Externalizadas mediante `env_file` (`./.env`, `required: false`) y plantilla `.env.example` sin secretos reales en Git; `APP_KEY` autogenerado con permisos `600` si se omite. |
| **Construcción de imágenes** | Imagen monolítica con herramientas de compilación y dependencias de desarrollo (`require-dev`). | Dockerfiles multi-stage (`ext-builder` + `vendor` + `runtime` en PHP 8.4 Alpine; `node:24-alpine` + `nginx-unprivileged:1.27-alpine`) con `--no-dev --classmap-authoritative` y `.dockerignore`. |
| **Privilegios de ejecución** | Procesos ejecutándose como `root` con capacidades Linux completas. | Usuario no privilegiado dedicado `appuser` (UID 1000) en `backend` y `worker`, `nginx-unprivileged` con `read_only: true` en `frontend`, `no-new-privileges:true` y `cap_drop: [ALL]`. |
| **Exposición de puertos** | Servicios de datos (`5432`, `6379`) expuestos al host mediante `ports:`. | `ports:` eliminado en `db`, `redis` y `backend`; uso exclusivo de `expose:` sobre la red interna `backend-net` (`internal: true`). Único punto de entrada: `frontend` en `${APP_PORT:-8080}:8080`. |
| **Persistencia y montajes** | Riesgo de pérdida de datos al recrear contenedores o uso de bind mounts de código fuente en producción. | Volúmenes nombrados gestionados por Docker (`mediturno-pgdata`, `mediturno-redisdata` con AOF y `mediturno-backend-storage`) y cero bind mounts de código fuente. |
| **Salud y resiliencia** | Arranque desordenado con fallos de conexión inicial y sin recuperación automática ante caídas. | `healthcheck` real en los 5 servicios (`pg_isready`, `redis-cli ping`, `cgi-fcgi` sobre `/api/v1/health`, `pgrep` en `worker`, `wget` en `/healthz`), `depends_on` con `condition: service_healthy` y `restart: unless-stopped`. |

## Despliegue en máquina limpia

Requisitos previos: Git y Docker Engine con Docker Compose v2 (`docker compose`).

```bash
# 1. Clonar el repositorio
git clone <URL_DEL_REPOSITORIO>
cd unidad3-melanie

# 2. (Recomendado) Crear el archivo .env a partir de la plantilla y ajustar contraseñas si se desea
cp .env.example .env

# 3. Construir imágenes y levantar toda la arquitectura en segundo plano
docker compose up -d --build
```

> En Windows PowerShell, el paso 2 equivale a `Copy-Item .env.example .env`. El bloque `env_file` está configurado con `required: false`, por lo que `docker compose up -d --build` también funciona directamente sin crear `.env` manualmente.

Accesos disponibles (puerto por defecto `8080`, configurable mediante `APP_PORT`):

- **Aplicación web (SPA):** http://localhost:8080
- **Health check de la API (PostgreSQL + Redis):** http://localhost:8080/api/v1/health
- **Health check del proxy Nginx:** http://localhost:8080/healthz

## Verificación y diagnóstico operativo

### 1. Estado de servicios, logs y consumo de recursos

```bash
# Verificar que los 5 servicios estén en estado healthy y que solo frontend publique el puerto 8080
docker compose ps

# Inspeccionar logs en vivo (arranque limpio, migraciones y actividad del worker)
docker compose logs -f

# Consultar consumo de CPU y memoria en tiempo real
docker compose stats --no-stream
```

### 2. Verificación de ejecución sin privilegios (`non-root`)

```bash
docker compose exec backend sh -c "whoami && id"
docker compose exec worker sh -c "whoami && id"
```

Salida esperada en ambos servicios: `appuser` (`uid=1000(appuser) gid=1000(appuser)`).

### 3. Comprobación de salud de la API (PostgreSQL y Redis)

```bash
curl -s http://localhost:8080/api/v1/health
```

```powershell
# Alternativa en PowerShell
Invoke-RestMethod http://localhost:8080/api/v1/health
```

Respuesta esperada: HTTP `200` con `"status": "ok"`, `"database": "ok"` y `"redis": "ok"`.

### 4. Prueba de cierre de puertos `5432` y `6379` desde el host

En Linux/macOS:

```bash
nc -zv 127.0.0.1 5432
nc -zv 127.0.0.1 6379
```

En Windows PowerShell:

```powershell
Test-NetConnection -ComputerName 127.0.0.1 -Port 5432
Test-NetConnection -ComputerName 127.0.0.1 -Port 6379
```

Resultado esperado: conexión rechazada (`Connection refused` / `TcpTestSucceeded : False`) en ambos puertos, mientras `backend` y `worker` se comunican normalmente con `db:5432` y `redis:6379` por DNS interno.

### 5. Prueba de persistencia de datos ante recreación de contenedores

```bash
# Detener y eliminar contenedores conservando volúmenes nombrados
docker compose down

# Levantar nuevamente sin pérdida de registros en PostgreSQL ni en Redis
docker compose up -d
docker compose ps
```

Para reiniciar completamente desde cero (eliminando volúmenes y volviendo a migrar y sembrar):

```bash
docker compose down -v
docker compose up -d --build
```

### 6. Prueba de recuperación automática ante caída simulada

```bash
# Simular caída abrupta del worker (o de backend)
docker kill $(docker compose ps -q worker)

# Verificar tras unos segundos que Docker reinició automáticamente el contenedor y volvió a healthy
docker compose ps
```

## Cuentas de demostración

Disponibles automáticamente tras el primer arranque (contraseña para todas: `password`):

| Rol | Clínica / Alcance | Correo | Contraseña |
|-----|-------------------|--------|------------|
| Super Admin | Plataforma central | `superadmin@mediturno.test` | `password` |
| Paciente | Global (ambas clínicas) | `patient@mediturno.test` | `password` |
| Administrador | Clínica MediTurno Norte | `admin@mediturno.test` | `password` |
| Médico | Clínica MediTurno Norte | `doctor@mediturno.test` | `password` |
| Administrador | Clínica MediTurno Sur | `admin@clinicasur.test` | `password` |
| Médico | Clínica MediTurno Sur | `doctor@clinicasur.test` | `password` |

## Pruebas y calidad

### Backend (PHPUnit + Laravel Pint)

```powershell
cd backend
php artisan test
./vendor/bin/pint --test
```

### Frontend (Vitest + ESLint + Build)

```powershell
cd frontend
npm test
npm run lint
npm run build
```

## Documentación

- [README del backend](backend/README.md)
- [README del frontend](frontend/README.md)
- [Requisitos y reglas de negocio](docs/requirements.md)
- [Casos de uso](docs/use-cases.md)
- [Modelo de datos](docs/database.md)
- [Contrato de API v1](docs/api.md)
- [Plan de tareas OpenSpec](openspec/changes/add-mediturno-mvp/tasks.md)
