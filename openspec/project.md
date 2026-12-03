# Project Context: MediTurno

## Purpose

MediTurno es una aplicación web académica para la gestión y reserva de citas médicas.
Permite a pacientes consultar especialidades, médicos y disponibilidad, y reservar,
cancelar o reprogramar citas. Los médicos administran su agenda y los administradores
supervisan el sistema. Fuente original: [`contex.md`](../contex.md).

## Tech Stack

| Capa | Tecnología |
|------|-----------|
| Frontend | React 18 + Vite, React Router, TanStack Query, Axios, React Hook Form + Zod |
| Backend | Laravel 13 (PHP 8.4), API REST, Laravel Sanctum (tokens) |
| Base de datos | PostgreSQL 16 (Docker, puerto `55432`) |
| ORM | Eloquent (modelos, relaciones, migraciones, seeders, factories) |
| Pruebas backend | PHPUnit (Unit, Feature, autorización, concurrencia y queries) |
| Pruebas frontend | Vitest + React Testing Library |
| Herramientas | Git + GitHub, Postman / Thunder Client |

## Repository Layout

```
unidad3-melanie/
├── backend/        # Laravel API
├── frontend/       # React (Vite)
└── openspec/       # Especificaciones y tareas
```

## Architecture

- **Backend: monolito modular.** Código organizado por dominio en `app/Modules/<Modulo>`
  (Auth, Users, Specialties, Doctors, Schedules, Appointments, Admin, Notifications).
  Cada módulo contiene `Controllers`, `Requests`, `Resources`, `Services`, `Policies`.
  Los modelos Eloquent viven en `app/Models`.
- **Frontend: cliente SPA independiente** que consume la API vía HTTP/JSON.
  Organización por features (`src/features/<feature>`) con patrón contenedor-presentacional.
- **Sin microservicios, colas ni Redis** en la primera versión.

## Project Conventions

### Code Style
- Código, identificadores y comentarios en inglés. Documentación en español.
- Backend: PSR-12, `laravel/pint`. Controladores delgados; la lógica de negocio vive en `Services`.
- Frontend: ESLint + Prettier, componentes funcionales con hooks, nombres de componentes en PascalCase.

### API Conventions
- Prefijo `/api/v1`. JSON en `snake_case`.
- Respuestas con API Resources. Errores con formato uniforme:
  `{ "message": string, "errors"?: { field: string[] }, "code"?: string }`.
- Códigos: `200/201` éxito, `401` no autenticado, `403` sin permiso, `404` no encontrado,
  `409` conflicto de horario, `422` validación.
- Paginación estándar de Laravel (`data`, `links`, `meta`).
- Fechas en ISO 8601. Zona horaria única del sistema: `America/Guayaquil` (Ecuador continental, UTC-5, sin horario de verano).
  Se almacena en `timestamptz` y se configura en `APP_TIMEZONE`.

### Testing Strategy
- **Prioridad en PHPUnit:** Unit tests para servicios de dominio (`SlotGenerator`, reglas y transiciones) y Feature tests por endpoint (camino feliz, validación 422, autorización 401/403, conflictos 409).
- Tests de integridad en PostgreSQL (`mediturno_test`): restricción única parcial, transacciones, reprogramación atómica y detección de consultas N+1.
- En frontend: Vitest + React Testing Library para flujos críticos.

### Git Workflow
- Rama `main` + ramas `feat/*`, `fix/*`. Conventional commits.

## Domain Context

- Roles: `admin`, `doctor`, `patient`.
- Estados de cita: `confirmed`, `cancelled`, `completed`, `no_show`
  (decisión: la reserva válida se confirma automáticamente; se omite `pending`).
- Un slot es un intervalo `[starts_at, ends_at)` derivado de la agenda del médico.

## Important Constraints

- Toda validación de disponibilidad ocurre en el backend; nunca se confía en el frontend.
- Las operaciones de reserva/cancelación/reprogramación son transaccionales y seguras ante concurrencia.
- Solo datos ficticios. Fuera de alcance: historias clínicas, recetas, telemedicina, pagos,
  integraciones externas, microservicios.
