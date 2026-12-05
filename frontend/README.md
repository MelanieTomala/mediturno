# MediTurno — Frontend

SPA en React 18 + Vite para el catálogo público y los espacios de paciente, médico y administrador. Consume el backend Laravel de este repositorio. La interfaz está en español y usa la zona `America/Guayaquil` para todas las fechas.

## Desarrollo

Requiere Node.js 22.12 o posterior y la API disponible en `http://localhost:8080`.

```powershell
cd frontend
npm ci
Copy-Item .env.example .env
npm run dev
```

Abrir `http://localhost:5173`. El puerto es fijo para coincidir con CORS del backend. Usar el nombre `localhost`: si se accede por otra dirección, debe incluirse ese origen en `FRONTEND_URL` del backend.

La variable opcional `VITE_API_URL` configura la URL completa de la API, incluido `/api/v1`. Sin `.env`, el cliente utiliza `http://localhost:8080/api/v1`. La variable `VITE_DEFAULT_TENANT` define la clínica predeterminada en desarrollo local (por defecto `clinica-norte`). Las variables de Vite son públicas; no contienen secretos.

## Configuración Multi-Tenant

La SPA soporta múltiples clínicas independientes sobre la misma instancia de aplicación:

- **Resolución de clínica (`src/lib/tenant.js`):** prioriza el subdominio del navegador (por ejemplo `clinica-norte.localhost` o `clinica-norte.mediturno.com`, ignorando subdominios reservados como `www`, `api`, `admin`, `central` y `localhost`), luego `localStorage` (`mediturno.tenant`) y finalmente `VITE_DEFAULT_TENANT`.
- **Header `X-Tenant-Slug`:** el cliente Axios (`src/api/client.js`) inyecta `X-Tenant-Slug` automáticamente en todas las rutas de clínica y lo omite en rutas centrales (`/central/*`).
- **Aislamiento de sesión y caché:** cada clínica almacena su token de forma aislada en `mediturno.token.<slug>` (y el portal central en `mediturno.token.central`). Cambiar de clínica limpia la caché de TanStack Query y recarga el branding (`name`, `primary_color`, `logo_url`) y la zona horaria (`timezone`).
- **Selector rápido (`TenantSwitcher`):** en entorno local (`localhost`), el encabezado público y la barra lateral muestran un selector para alternar instantáneamente entre clínicas (`clinica-norte`, `clinica-sur` o cualquier slug personalizado).
- **Clínicas demo sembradas:**
  - `clinica-norte` — Clínica MediTurno Norte (`patient@mediturno.test`, `doctor@mediturno.test`, `admin@mediturno.test` / contraseña `password`).
  - `clinica-sur` — Clínica MediTurno Sur (`patient.sur@mediturno.test`, `doctor.sur@mediturno.test`, `admin.sur@mediturno.test` / contraseña `password`).
- **Portal Central (`super_admin`):** accesible en `/central/login` (credenciales demo: `superadmin@mediturno.test` / `password`), con panel de métricas globales (`/central`) y gestión de clínicas (`/central/tenants`: alta atómica de clínica + administrador inicial, configuración de reglas/branding y suspensión/activación).

Para levantar la API existente, desde `backend/`:

```powershell
php artisan serve --port=8080
```

Esto requiere que las dependencias, PostgreSQL y las migraciones del backend ya estén preparados. El frontend no ejecuta migraciones ni seeders.

## Funcionalidades

| Espacio        | Rutas                                                            | Operaciones                                                                     |
| -------------- | ---------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| Público        | `/`, `/specialties`, `/doctors`, `/doctors/:id`                  | Inicio, especialidades, búsqueda y paginación de médicos, perfil profesional    |
| Acceso         | `/login`, `/register`                                            | Login, registro de pacientes, validación local y errores del servidor           |
| Paciente       | `/patient`, `/patient/book`, `/patient/appointments`             | Resumen, reserva guiada, próximas citas e historial                             |
| Médico         | `/doctor`, `/doctor/schedules`                                   | Agenda diaria o de 7 días, franjas semanales, bloqueos                          |
| Administración | `/admin`, `/admin/specialties`, `/admin/doctors`, `/admin/users` | Indicadores, CRUD del catálogo y usuarios, activación/desactivación             |
| Administración | `/admin/appointments`, `/admin/schedules`, `/admin/occupancy`    | Citas globales, disponibilidad por profesional y reporte de ocupación           |
| Cuenta         | `/profile`, `/notifications`, `/appointments/:id`                | Perfil, contraseña, notificaciones, detalle y acciones de cita                  |
| Portal Central | `/central/login`, `/central`, `/central/tenants`                 | Acceso `super_admin`, métricas globales, alta, edición y suspensión de clínicas |

Las citas se cancelan y reprograman desde su detalle. El paciente necesita al menos 2 horas de anticipación y los permisos `can_cancel` / `can_reschedule` del servidor. El médico debe proporcionar un motivo de cancelación; las acciones de atención e inasistencia aparecen una vez iniciada la cita. El servidor vuelve a validar cada operación.

La reserva consulta disponibilidad por fecha, limita a hoy + 60 días y muestra confirmación únicamente después de recibir la respuesta del servidor. Un conflicto 409 borra la selección, actualiza los horarios y obliga a elegir otro turno. Las mutaciones actualizan las consultas relacionadas, incluyendo notificaciones y ocupación.

## Organización

- `src/app/`: router, layouts y estilos responsivos.
- `src/api/`: cliente Axios y funciones por recurso.
- `src/features/`: módulos de autenticación, catálogo, citas, agendas, administración y notificaciones. El flujo de citas separa contenedores, componentes y hooks.
- `src/components/ui/`: controles con labels, mensajes, tablas, paginación, diálogo modal nativo y avisos.
- `src/lib/`: fechas, errores y hooks compartidos.
- `src/test/`: pruebas de integración con React Testing Library y API simulada mediante MSW.

React Router controla el acceso por rol; TanStack Query administra los datos remotos. Axios envía el token Bearer y limpia la sesión ante 401. El token se conserva en `localStorage` conforme al diseño del proyecto; nunca se guardan contraseñas. Los cambios de sesión entre pestañas actualizan el usuario y vacían la caché.

Se usan React Hook Form y Zod para autenticación y React Hook Form para los formularios de gestión. Los errores 422 se asocian a sus campos. El backend es la autoridad para reglas, permisos y concurrencia.

La referencia visual es la plantilla Materio disponible en `mockups/materio-mui-nextjs-admin-template-free/`: navegación lateral, tarjetas y acento morado. La implementación usa CSS propio y Lucide, sin depender de Next.js ni MUI. Las fuentes DM Sans y Manrope se cargan desde Google Fonts con alternativas locales.

## Scripts y verificación

```powershell
npm run test
npm run lint
npm run format:check
npm run build
```

También están disponibles `npm run test:watch`, `npm run format` y `npm run preview`.

La suite prueba login de los tres roles, errores 422, registro, rutas protegidas, sesión vencida, selección y reserva de turno, conflictos 409, zona horaria, solapamiento de franjas, restricciones de cancelación, atención, bloqueos, administración, notificaciones, branding dinámico multi-tenant, pantallas de clínica suspendida/inexistente y flujo completo del portal central `super_admin`. MSW está limitado a las pruebas: el frontend de desarrollo y producción siempre llama a la API configurada, sin datos simulados como respaldo.

## Comprobación pendiente contra la API real

La compilación y las pruebas automatizadas no sustituyen la validación manual de los tres roles. En esta implementación no se pudo hacer esa revisión: la API no estaba disponible en el puerto 8080 y el navegador no autorizó el acceso local. Consultar F8.2 y F8.3 en `../openspec/changes/add-mediturno-mvp/tasks-frontend.md`.

Cuando el entorno existente esté preparado, verificar:

1. Iniciar sesión con las cuentas ficticias ya existentes y comprobar la navegación de cada rol.
2. Reservar, consultar, reprogramar y cancelar una cita como paciente.
3. Revisar agenda, franjas y bloqueos; registrar atención e inasistencia como médico.
4. Crear y editar catálogo y usuarios; consultar métricas y ocupación como administrador.
5. Revisar notificaciones, teclado, foco de diálogos, contraste y vistas móviles.

El seeder del backend define `patient@mediturno.test`, `doctor@mediturno.test` y `admin@mediturno.test`, con contraseña `password`. Estas cuentas solo existen si ese seeder ya fue ejecutado. No se ejecutó durante el trabajo del frontend.

## Publicación

`npm run build` genera `dist/`. El servidor estático debe devolver `index.html` para las rutas de la SPA (por ejemplo, `try_files $uri $uri/ /index.html` en Nginx), y la URL de la API y CORS deben configurarse para el origen publicado antes de compilar. El servidor de Vite es para desarrollo local.
