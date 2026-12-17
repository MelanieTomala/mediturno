# MediTurno

Aplicación web multi-tenant para la gestión y reserva de citas médicas, con catálogo público, portal de pacientes, agenda médica, panel administrativo por clínica, panel central de plataforma y notificaciones.

## Stack

- **Frontend:** React 18, Vite, React Router, TanStack Query, Axios, React Hook Form + Zod (`frontend/`)
- **Backend:** Laravel 13 (PHP 8.4 + PHP-FPM), API REST `/api/v1` + Laravel Sanctum (`backend/`)
- **Proxy inverso:** Nginx unprivileged (`nginxinc/nginx-unprivileged:1.27-alpine`) sirviendo la SPA y enrutando `/api/*` por FastCGI
- **Base de datos:** PostgreSQL 16 (`America/Guayaquil`, aislada en red interna Docker)
- **Contenedores:** Docker Compose (`db`, `backend`, `frontend`)
- **Pruebas:** PHPUnit y Vitest + React Testing Library + MSW

## Estructura

```text
.
├── backend/            # API REST en Laravel (arquitectura monolítica modular)
├── frontend/           # SPA en React 18 + Vite (público, paciente, médico, admin y central)
├── docker/             # Dockerfiles multi-stage, PHP-FPM, OPcache, Nginx y scripts de arranque
├── docs/               # Requisitos, casos de uso, modelo de datos y contrato de API
├── openspec/           # Especificaciones OpenSpec y listas de tareas
├── .env.example        # Variables de entorno para Docker Compose
├── docker-compose.yml
└── README.md
```

## Puesta en marcha con Docker Compose (un solo comando)

Levanta PostgreSQL, ejecuta las migraciones, aplica los seeds de demostración de forma idempotente (solo cuando la base está vacía) y expone la aplicación completa tras un único punto de entrada:

```powershell
docker compose up --build -d
```

Opcionalmente, si desea personalizar puerto, credenciales o desactivar los seeds automáticos, copie `.env.example` a `.env` antes de ejecutar el comando anterior:

```powershell
Copy-Item .env.example .env
```

Accesos disponibles (puerto por defecto `8080`, configurable mediante `APP_PORT`):

- **Aplicación web (SPA):** http://localhost:8080
- **Health check de la API (incluye verificación de BD):** http://localhost:8080/api/v1/health
- **Health check del proxy Nginx:** http://localhost:8080/healthz

### Verificación y reinicio

```powershell
# Verificar estado y healthchecks de los 3 contenedores
docker compose ps

# Comprobar salud de la API y conexión a PostgreSQL
Invoke-RestMethod http://localhost:8080/api/v1/health

# Detener el stack conservando los datos
docker compose down

# Reiniciar desde cero (elimina volúmenes y vuelve a migrar/sembrar)
docker compose down -v
docker compose up --build -d
```

## Arquitectura endurecida en Docker

- **Imágenes multi-stage sin root:** el backend compila extensiones PHP en `ext-builder`, instala dependencias de producción en `vendor` y ejecuta PHP-FPM 8.4 como usuario no root `appuser` (UID 1000) con OPcache habilitado; el frontend compila con Node 22 y sirve archivos estáticos con `nginxinc/nginx-unprivileged:1.27-alpine` en modo de sistema de archivos de solo lectura (`read_only: true`).
- **Aislamiento de red y puerto único:** PostgreSQL vive exclusivamente en la red interna `backend-net` (`internal: true`) sin ningún puerto expuesto al host. El backend no expone puertos al host. Solo `frontend` (Nginx) publica `${APP_PORT:-8080}:8080` en `frontend-net`.
- **Sin Redis por diseño:** la aplicación no utiliza Redis (caché, sesiones y colas no dependen de Redis), por lo que no se despliegan servicios innecesarios.
- **Resiliencia y seguridad de contenedores:** `restart: unless-stopped`, `security_opt: ["no-new-privileges:true"]`, reducción de capacidades Linux (`cap_drop: ["ALL"]`) y healthchecks reales en los tres servicios (`pg_isready`, `cgi-fcgi` sobre `/api/v1/health` y `wget` sobre `/healthz`) con `depends_on` condicionado a `service_healthy`.
- **Arranque inmutable e idempotente:** sin montajes bind del código fuente en producción, sin instalación de dependencias en tiempo de ejecución y con persistencia automática de `APP_KEY` en el volumen de almacenamiento del backend si no se proporciona por variable de entorno.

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
