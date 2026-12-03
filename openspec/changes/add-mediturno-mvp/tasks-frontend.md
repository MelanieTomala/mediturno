# Tasks — Frontend (React + Vite)

> Orden cronológico. Cada fase depende de las anteriores y del endpoint backend indicado (→ B#).
> Convención: contenedores en `features/<x>/containers`, presentacionales en `features/<x>/components`,
> llamadas HTTP en `api/<recurso>.js`, hooks de datos con TanStack Query en `features/<x>/hooks`.

## F0. Configuración del entorno (→ B1)
- [x] F0.1 Crear proyecto React 18 + Vite en `frontend/`
- [x] F0.2 Instalar dependencias: `react-router-dom`, `@tanstack/react-query`, `axios`, `react-hook-form`, `zod`, `@hookform/resolvers`, `dayjs`
- [x] F0.3 Configurar CSS propio responsivo con referencia visual Materio e iconos Lucide
- [x] F0.4 Configurar ESLint + Prettier, alias `@/` → `src/`
- [x] F0.5 Configurar Vitest + React Testing Library + MSW para mocks de API
- [x] F0.6 Variables de entorno `.env` (`VITE_API_URL=http://localhost:8080/api/v1`)
- [x] F0.7 Crear estructura de carpetas (`app/`, `api/`, `features/`, `components/ui/`, `lib/`)

## F1. Base de la aplicación
- [x] F1.1 Cliente Axios con `baseURL`, interceptor de token y de `401` (logout + redirect a login)
- [x] F1.2 Utilidad `parseApiError` (mapea `errors` de 422 a campos del formulario y `code` de 409 a mensajes)
- [x] F1.2b Utilidad de fechas `lib/dates.js` con `dayjs` + plugins `utc`/`timezone` fijada en `America/Guayaquil`
- [x] F1.3 `QueryClientProvider`, `AuthProvider` y router principal
- [x] F1.4 Componentes UI base: `Button`, `Input`, `Select`, `Modal`, `Table`, `Pagination`, `Badge` (estado de cita), `Spinner`, `EmptyState`, `Toast`
- [x] F1.5 Layout compartido `AppLayout` con navegación y rutas protegidas por rol
- [x] F1.6 Página 404 y página de acceso denegado

## F2. Autenticación (→ B4)
- [x] F2.1 Páginas `Login` y `Register` con React Hook Form + Zod
- [x] F2.2 `AuthProvider`: persistir token, cargar `/me` al iniciar, `logout()`
- [x] F2.3 `ProtectedRoute` con roles y `RoleHome` (redirige según `role` a su panel)
- [x] F2.4 Página `Profile` (ver/editar datos propios)
- [x] F2.5 Tests: login exitoso, errores de validación, redirección por rol

## F3. Catálogo público: especialidades y médicos (→ B5)
- [x] F3.1 Página `Specialties` (listado de tarjetas)
- [x] F3.2 Página `DoctorsBySpecialty` con filtro y paginación
- [x] F3.3 Página `DoctorDetail` (perfil + especialidades + acceso a reservar)

## F4. Flujo de reserva del paciente (→ B7.1–B7.4)
- [x] F4.1 Wizard de reserva: especialidad → médico → fecha → slot → confirmación
- [x] F4.2 Selector de fecha nativo en `SlotPicker`, limitado a hoy … +60 días
- [x] F4.3 Cuadrícula de horarios en `SlotPicker` que consume `/doctors/{id}/availability`
- [x] F4.4 Confirmación con motivo opcional y `POST /appointments`
- [x] F4.5 Manejo de `409 SLOT_TAKEN` / `PATIENT_OVERLAP`: mensaje claro + refetch de disponibilidad
- [x] F4.6 Pantalla de éxito con resumen de la cita
- [x] F4.7 Tests del wizard (incluye caso 409)

## F5. Gestión de citas del paciente (→ B7.5–B7.7)
- [x] F5.1 Página `MyAppointments` con pestañas (próximas / historial) y filtros por estado
- [x] F5.2 Detalle de cita con `Badge` de estado
- [x] F5.3 Cancelar con modal de confirmación; deshabilitar si faltan < 2 h (el backend sigue siendo la autoridad)
- [x] F5.4 Reprogramar reutilizando `SlotPicker`
- [x] F5.5 Invalidación de queries tras cancelar/reprogramar

## F6. Panel del médico (→ B6, B7.8)
- [x] F6.1 Página `DoctorAgenda` (vista diaria/semanal de citas)
- [x] F6.2 Acciones `completed` / `no_show` en citas iniciadas
- [x] F6.2b Cancelar cita propia desde la agenda con modal y motivo obligatorio (→ B7.6)
- [x] F6.3 Página `MySchedule`: CRUD de franjas semanales con validación de solape en UI
- [x] F6.4 Gestión de bloqueos con visualización de conflictos (409)
- [x] F6.5 Edición de perfil profesional (teléfono, biografía)

## F7. Panel administrativo (→ B8)
- [x] F7.1 Página `AdminDashboard` con tarjetas de indicadores y filtro de rango de fechas
- [x] F7.2 Gestión de especialidades (crear, editar, desactivar)
- [x] F7.3 Gestión de médicos (alta con selección múltiple de especialidades, edición)
- [x] F7.4 Gestión de usuarios (listado, búsqueda, activar/desactivar)
- [x] F7.5 Listado global de citas con filtros + cancelar/reprogramar en nombre del paciente
- [x] F7.6 Reporte de ocupación por médico (tabla + barra de porcentaje)

## F8. Notificaciones, integración y cierre (→ B8.5, B9)
- [x] F8.1 Campana de notificaciones con contador `unread_count` y marcado como leída
- [x] F8.2 Pruebas end-to-end manuales de los flujos completos por rol contra la API real con datos sembrados
- [x] F8.3 Revisión de accesibilidad básica (labels, foco, contraste) y estados de carga/vacío/error
- [x] F8.4 Build de producción (`npm run build`) sin warnings
- [x] F8.5 `README.md` frontend (instalación, variables de entorno, scripts)

## Estado de verificación del frontend

- Implementación F0–F8 completada y cerrada con `frontend/.env` configurado para `http://localhost:8080/api/v1`.
- Suite Vitest + React Testing Library + MSW (`24/24` tests), ESLint y `npm run build` verificados en verde.
- F8.2 verificado contra la API Laravel real en `http://localhost:8080/api/v1` (CORS `http://localhost:5173`) con PostgreSQL sembrado (`migrate:fresh --seed`): catálogo público (10 especialidades, 20 médicos), flujo paciente (login, disponibilidad, reserva, reprogramación, cancelación, notificaciones), flujo médico (agenda, franjas, bloqueos) y flujo admin (dashboard, ocupación, usuarios).
- F8.3 verificado a nivel de componentes y estilos: `htmlFor`/labels, atributos `aria-*`, `<dialog>` nativo con foco restaurado, enlace para saltar al contenido, `:focus-visible`, estados de carga/vacío/error y `@media` responsivos en `src/components/ui/`, `src/app/` y `src/features/`. (Nota: el servidor MCP de Chrome no pudo adjuntarse porque el debugging remoto de Chrome no está habilitado en el equipo.)
