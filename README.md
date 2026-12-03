# MediTurno

Aplicación web académica para la gestión y reserva de citas médicas.

## Stack

- **Frontend:** React + Vite (`frontend/`)
- **Backend:** Laravel API REST + Sanctum (`backend/`)
- **Base de datos:** PostgreSQL 16 (Docker, puerto `55432`)
- **Pruebas backend:** PHPUnit (Unit y Feature tests sobre `mediturno_test`)

## Estructura

```
.
├── backend/        # API REST en Laravel (arquitectura monolítica modular)
├── frontend/       # SPA en React (fase F0)
├── docs/           # Requisitos, casos de uso, modelo de datos y contrato de API
├── openspec/       # Especificaciones OpenSpec y listas de tareas cronológicas
└── docker-compose.yml
```

## Puesta en marcha rápida (Backend)

```powershell
# 1. Levantar PostgreSQL (crea las bases mediturno y mediturno_test)
docker compose up -d

# 2. Instalar dependencias y migrar
cd backend
composer install
php artisan migrate

# 3. Levantar el servidor en el puerto 8080 (8000 suele estar ocupado localmente)
php artisan serve --port=8080

# 4. Ejecutar pruebas
php artisan test
```

## Documentación

- [Requisitos y reglas de negocio](docs/requirements.md)
- [Casos de uso](docs/use-cases.md)
- [Modelo de datos](docs/database.md)
- [Contrato de API v1](docs/api.md)
- [Plan de tareas OpenSpec](openspec/changes/add-mediturno-mvp/tasks.md)
