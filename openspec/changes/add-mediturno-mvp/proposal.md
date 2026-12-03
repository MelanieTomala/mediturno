# Change: add-mediturno-mvp

## Why

No existe un sistema para coordinar citas entre pacientes y profesionales de salud.
Se necesita una primera versión funcional (MVP académico) que cubra el ciclo completo
de agendamiento con reglas de negocio robustas y verificación automatizada con PHPUnit.

## What Changes

- **ADDED** capacidad `auth`: registro, login, logout, perfil y control de acceso por rol (Sanctum).
- **ADDED** capacidad `specialties`: CRUD y desactivación de especialidades.
- **ADDED** capacidad `doctors`: gestión de médicos y asociación muchos-a-muchos con especialidades.
- **ADDED** capacidad `schedules`: agendas semanales, duración de turnos y bloqueos.
- **ADDED** capacidad `appointments`: disponibilidad, reserva, cancelación, reprogramación y estados,
  con protección transaccional ante concurrencia.
- **ADDED** capacidad `admin-dashboard`: indicadores, gestión de usuarios y ocupación de agendas.
- **ADDED** capacidad `notifications`: registro interno (simulado) de avisos.
- **ADDED** frontend React con paneles por rol (paciente, médico, administrador).

## Impact

- Specs afectadas: todas nuevas (`auth`, `specialties`, `doctors`, `schedules`, `appointments`,
  `admin-dashboard`, `notifications`).
- Código: nuevos proyectos `backend/` (Laravel) y `frontend/` (React).
- Base de datos: esquema inicial PostgreSQL vía migraciones.

## Execution Order

Las tareas están divididas por capa y ordenadas cronológicamente:

1. [`tasks-backend.md`](./tasks-backend.md) — fases B0–B9.
2. [`tasks-frontend.md`](./tasks-frontend.md) — fases F0–F8.
3. [`tasks.md`](./tasks.md) — índice y línea de tiempo combinada (dependencias entre capas).
