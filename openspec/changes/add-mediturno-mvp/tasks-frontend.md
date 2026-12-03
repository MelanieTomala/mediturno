# Tasks — Frontend (React + Vite)

> Orden cronológico. Cada fase depende de las anteriores y del endpoint backend indicado (→ B#).
> Convención: contenedores en `features/<x>/containers`, presentacionales en `features/<x>/components`,
> llamadas HTTP en `api/<recurso>.js`, hooks de datos con TanStack Query en `features/<x>/hooks`.

## F0. Configuración del entorno (→ B1)
- [ ] F0.1 Crear proyecto en `frontend/` con `npm create vite@latest frontend -- --template react`
- [ ] F0.2 Instalar dependencias: `react-router-dom`, `@tanstack/react-query`, `axios`, `react-hook-form`, `zod`, `@hookform/resolvers`, `dayjs`
- [ ] F0.3 Elegir librería de UI/estilos (ej. Tailwind CSS) y configurarla
- [ ] F0.4 Configurar ESLint + Prettier, alias `@/` → `src/`
- [ ] F0.5 Configurar Vitest + React Testing Library + MSW para mocks de API
- [ ] F0.6 Variables de entorno `.env` (`VITE_API_URL=http://localhost:8080/api/v1`)
- [ ] F0.7 Crear estructura de carpetas (`app/`, `api/`, `features/`, `components/ui/`, `lib/`)

## F1. Base de la aplicación
- [ ] F1.1 Cliente Axios con `baseURL`, interceptor de token y de `401` (logout + redirect a login)
- [ ] F1.2 Utilidad `parseApiError` (mapea `errors` de 422 a campos del formulario y `code` de 409 a mensajes)
- [ ] F1.2b Utilidad de fechas `lib/dates.js` con `dayjs` + plugins `utc`/`timezone` fijada en `America/Guayaquil`
- [ ] F1.3 `QueryClientProvider`, `AuthProvider` y router principal
- [ ] F1.4 Componentes UI base: `Button`, `Input`, `Select`, `Modal`, `Table`, `Pagination`, `Badge` (estado de cita), `Spinner`, `EmptyState`, `Toast`
- [ ] F1.5 Layouts por rol (`PatientLayout`, `DoctorLayout`, `AdminLayout`) con navegación
- [ ] F1.6 Página 404 y página de acceso denegado

## F2. Autenticación (→ B4)
- [ ] F2.1 Páginas `Login` y `Register` con React Hook Form + Zod
- [ ] F2.2 `AuthProvider`: persistir token, cargar `/me` al iniciar, `logout()`
- [ ] F2.3 `ProtectedRoute` y `RoleRoute` (redirige según `role` a su panel)
- [ ] F2.4 Página `Profile` (ver/editar datos propios)
- [ ] F2.5 Tests: login exitoso, errores de validación, redirección por rol

## F3. Catálogo público: especialidades y médicos (→ B5)
- [ ] F3.1 Página `Specialties` (listado de tarjetas)
- [ ] F3.2 Página `DoctorsBySpecialty` con filtro y paginación
- [ ] F3.3 Página `DoctorDetail` (perfil + especialidades + acceso a reservar)

## F4. Flujo de reserva del paciente (→ B7.1–B7.4)
- [ ] F4.1 Wizard de reserva: especialidad → médico → fecha → slot → confirmación
- [ ] F4.2 Componente `DatePicker` limitado a hoy … +60 días
- [ ] F4.3 Componente `SlotGrid` que consume `/doctors/{id}/availability`
- [ ] F4.4 Confirmación con motivo opcional y `POST /appointments`
- [ ] F4.5 Manejo de `409 SLOT_TAKEN` / `PATIENT_OVERLAP`: mensaje claro + refetch de disponibilidad
- [ ] F4.6 Pantalla de éxito con resumen de la cita
- [ ] F4.7 Tests del wizard (incluye caso 409)

## F5. Gestión de citas del paciente (→ B7.5–B7.7)
- [ ] F5.1 Página `MyAppointments` con pestañas (próximas / historial) y filtros por estado
- [ ] F5.2 Detalle de cita con `Badge` de estado
- [ ] F5.3 Cancelar con modal de confirmación; deshabilitar si faltan < 2 h (el backend sigue siendo la autoridad)
- [ ] F5.4 Reprogramar reutilizando `DatePicker` + `SlotGrid`
- [ ] F5.5 Invalidación de queries tras cancelar/reprogramar

## F6. Panel del médico (→ B6, B7.8)
- [ ] F6.1 Página `DoctorAgenda` (vista diaria/semanal de citas)
- [ ] F6.2 Acciones `completed` / `no_show` en citas iniciadas
- [ ] F6.2b Cancelar cita propia desde la agenda con modal y motivo obligatorio (→ B7.6)
- [ ] F6.3 Página `MySchedule`: CRUD de franjas semanales con validación de solape en UI
- [ ] F6.4 Gestión de bloqueos con visualización de conflictos (409)
- [ ] F6.5 Edición de perfil profesional (teléfono, biografía)

## F7. Panel administrativo (→ B8)
- [ ] F7.1 Página `AdminDashboard` con tarjetas de indicadores y filtro de rango de fechas
- [ ] F7.2 Gestión de especialidades (crear, editar, desactivar)
- [ ] F7.3 Gestión de médicos (alta con selección múltiple de especialidades, edición)
- [ ] F7.4 Gestión de usuarios (listado, búsqueda, activar/desactivar)
- [ ] F7.5 Listado global de citas con filtros + cancelar/reprogramar en nombre del paciente
- [ ] F7.6 Reporte de ocupación por médico (tabla + barra de porcentaje)

## F8. Notificaciones, integración y cierre (→ B8.5, B9)
- [ ] F8.1 Campana de notificaciones con contador `unread_count` y marcado como leída
- [ ] F8.2 Pruebas end-to-end manuales de los flujos completos por rol contra la API real con datos sembrados
- [ ] F8.3 Revisión de accesibilidad básica (labels, foco, contraste) y estados de carga/vacío/error
- [ ] F8.4 Build de producción (`npm run build`) sin warnings
- [ ] F8.5 `README.md` frontend (instalación, variables de entorno, scripts)
