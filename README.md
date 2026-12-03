# MediTurno

Aplicación web para la gestión y reserva de citas médicas, con catálogo público, portal de pacientes, agenda médica, panel administrativo y notificaciones en tiempo real.

## Stack

- **Frontend:** React 18, Vite, React Router, TanStack Query, Axios, React Hook Form + Zod (`frontend/`)
- **Backend:** Laravel 13 (PHP 8.4), API REST `/api/v1` + Laravel Sanctum (`backend/`)
- **Base de datos:** PostgreSQL 16 (`America/Guayaquil`, puerto host `55432`)
- **Contenedores:** Docker Compose (`db`, `backend` en `8080`, `frontend` en `5173`)
- **Pruebas:** PHPUnit (81 tests en `mediturno_test`) y Vitest + React Testing Library + MSW (24 tests)

## Estructura

```text
.
├── backend/            # API REST en Laravel (arquitectura monolítica modular)
├── frontend/           # SPA en React 18 + Vite (público, paciente, médico y admin)
├── docker/             # Dockerfiles y scripts de inicialización (PostgreSQL, backend, frontend)
├── docs/               # Requisitos, casos de uso, modelo de datos y contrato de API
├── openspec/           # Especificaciones OpenSpec y listas de tareas completadas
├── docker-compose.yml
└── README.md
```

## Puesta en marcha con Docker Compose (recomendado)

Levanta PostgreSQL, la API Laravel y el frontend React listos para usar:

```powershell
# 1. Construir y levantar los 3 servicios (db, backend y frontend)
docker compose up --build -d

# 2. Poblar la base de datos con los datos de demostración
docker compose exec backend php artisan migrate:fresh --seed
```

Servicios disponibles:

- **Frontend:** http://localhost:5173
- **API Backend:** http://localhost:8080/api/v1/health
- **PostgreSQL:** `localhost:55432` (usuario/clave/BD: `mediturno`, BD de pruebas: `mediturno_test`)

Para detener el stack:

```powershell
docker compose down
```

## Cuentas de demostración

Disponibles tras ejecutar `php artisan migrate:fresh --seed` (contraseña para todas: `password`):

| Rol | Correo | Contraseña |
|-----|--------|------------|
| Administrador | `admin@mediturno.test` | `password` |
| Médico | `doctor@mediturno.test` | `password` |
| Paciente | `patient@mediturno.test` | `password` |

## Desarrollo local (sin contenedores de app)

Si prefieres ejecutar PHP y Node directamente en tu equipo usando solo PostgreSQL en Docker:

```powershell
# 1. Levantar solo PostgreSQL
docker compose up -d db

# 2. Backend
cd backend
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve --port=8080

# 3. Frontend (en otra terminal)
cd frontend
npm install
Copy-Item .env.example .env
npm run dev
```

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
