# Casos de uso — MediTurno

> Resultado de la tarea **B0.2**. Reglas (RN-xx) definidas en [`requirements.md`](./requirements.md).

## Diagrama general

```mermaid
flowchart LR
    V([Visitante])
    P([Paciente])
    M([Médico])
    A([Admin])

    V --> UC01[CU-01 Registrarse]
    V --> UC02[CU-02 Consultar catálogo]
    P --> UC03[CU-03 Reservar cita]
    P --> UC04[CU-04 Cancelar cita]
    P --> UC05[CU-05 Reprogramar cita]
    P --> UC06[CU-06 Consultar mis citas]
    M --> UC07[CU-07 Gestionar agenda]
    M --> UC08[CU-08 Registrar bloqueo]
    M --> UC04
    M --> UC09[CU-09 Atender cita]
    A --> UC10[CU-10 Gestionar catálogo y médicos]
    A --> UC11[CU-11 Gestionar usuarios]
    A --> UC12[CU-12 Supervisar sistema]
    A --> UC04
    A --> UC05
```

---

## CU-01 Registrarse
- **Actor:** Visitante
- **Precondición:** no autenticado.
- **Flujo principal:**
  1. Ingresa nombre, email, contraseña, confirmación, documento, fecha de nacimiento y teléfono.
  2. El sistema valida los datos y la unicidad de email y documento.
  3. Crea usuario `patient` + perfil en una transacción.
  4. Devuelve token y redirige al panel del paciente.
- **Flujos alternativos:**
  - 2a. Email o documento duplicado → `422`, se marcan los campos.
- **Postcondición:** paciente autenticado.

## CU-02 Consultar catálogo
- **Actor:** Visitante (o cualquier usuario)
- **Flujo principal:**
  1. Lista especialidades activas.
  2. Selecciona una y ve los médicos activos asociados (paginado).
  3. Abre el perfil de un médico.
- **Flujos alternativos:**
  - 2a. Especialidad sin médicos → estado vacío.

## CU-03 Reservar cita (flujo principal del sistema)
- **Actor:** Paciente
- **Precondición:** autenticado como paciente activo.
- **Flujo principal:**
  1. Selecciona especialidad → médico → fecha (hoy … +60 días).
  2. El sistema calcula la disponibilidad: agenda − bloqueos − citas confirmadas − slots pasados.
  3. Selecciona un slot y opcionalmente escribe el motivo.
  4. El backend abre una transacción, bloquea la fila del médico y revalida RN-03 a RN-08 y RN-13.
  5. Crea la cita `confirmed`, registra notificaciones para paciente y médico.
  6. Muestra el resumen de la cita.
- **Flujos alternativos:**
  - 4a. Otro paciente tomó el slot → `409 SLOT_TAKEN`; el frontend refresca la disponibilidad.
  - 4b. El paciente tiene otra cita solapada → `409 PATIENT_OVERLAP`.
  - 4c. Slot fuera de agenda, pasado o fuera de rango → `422`.
  - 4d. Slot bloqueado → `409 SLOT_BLOCKED`.
- **Postcondición:** el slot deja de estar disponible.

```mermaid
sequenceDiagram
    actor P as Paciente
    participant FE as React
    participant API as Laravel
    participant DB as PostgreSQL
    P->>FE: Elige médico y fecha
    FE->>API: GET /doctors/{id}/availability?date=
    API->>DB: agenda, bloqueos, citas del día
    API-->>FE: slots libres
    P->>FE: Elige slot y confirma
    FE->>API: POST /appointments
    API->>DB: BEGIN + SELECT doctor FOR UPDATE
    API->>DB: revalida reglas
    alt slot libre
        API->>DB: INSERT appointment (confirmed) + notifications
        API->>DB: COMMIT
        API-->>FE: 201 cita
    else slot ocupado o índice único violado
        API->>DB: ROLLBACK
        API-->>FE: 409 SLOT_TAKEN
        FE->>API: refetch disponibilidad
    end
```

## CU-04 Cancelar cita
- **Actores:** Paciente, Médico, Admin
- **Precondición:** cita `confirmed` y el actor tiene permiso sobre ella.
- **Flujo principal:**
  1. El actor solicita cancelar (el médico debe indicar un motivo).
  2. El sistema verifica permiso (RN-01/RN-02) y reglas de tiempo (RN-09).
  3. Cambia el estado a `cancelled`, guarda `cancelled_at`, `cancelled_by` y `cancellation_reason`.
  4. Notifica a la otra parte.
- **Flujos alternativos:**
  - 2a. Paciente a menos de 2 h → `422 CANCELLATION_WINDOW_CLOSED`.
  - 2b. Médico sin motivo → `422`.
  - 2c. Cita no `confirmed` → `422 INVALID_STATUS_TRANSITION`.
- **Postcondición:** el slot vuelve a estar disponible (RN-10).

## CU-05 Reprogramar cita
- **Actores:** Paciente, Admin
- **Precondición:** cita `confirmed`; el paciente está dentro de la ventana de 2 h.
- **Flujo principal:**
  1. Elige nueva fecha y slot (mismo médico u otro de la misma especialidad).
  2. El backend bloquea los médicos involucrados (en orden de `id`) y valida el nuevo slot.
  3. Actualiza la misma cita: guarda `previous_starts_at`, nuevo horario y `reschedule_count + 1`.
  4. Notifica a paciente y médico(s).
- **Flujos alternativos:**
  - 2a. Nuevo slot inválido u ocupado → `409`/`422`, la cita original no cambia.

## CU-06 Consultar mis citas
- **Actor:** Paciente
- **Flujo principal:** lista citas propias en pestañas *próximas* / *historial*, con filtro por estado y detalle de cada una.

## CU-07 Gestionar agenda
- **Actores:** Médico (propia), Admin
- **Flujo principal:**
  1. Crea, edita o elimina franjas (día, inicio, fin, duración de turno).
  2. El sistema valida rango, duración permitida y que no se solape con otra franja del mismo día.
- **Flujos alternativos:**
  - 2a. Eliminar/reducir una franja con citas futuras confirmadas → `409 SCHEDULE_CONFLICT`.

## CU-08 Registrar bloqueo
- **Actores:** Médico (propio), Admin
- **Flujo principal:** registra inicio, fin y motivo; los slots afectados dejan de ofrecerse.
- **Flujos alternativos:** existen citas confirmadas en el rango → `409 SCHEDULE_CONFLICT` con la lista de citas.

## CU-09 Atender cita
- **Actores:** Médico (propias), Admin
- **Flujo principal:** desde la agenda, marca una cita ya iniciada como `completed` o `no_show`.
- **Flujos alternativos:** cita futura o no `confirmed` → `422`.

## CU-10 Gestionar catálogo y médicos
- **Actor:** Admin
- **Flujo principal:** crea/edita/desactiva especialidades; registra médicos (usuario + perfil + especialidades) y los edita.
- **Flujos alternativos:** nombre o licencia duplicados → `422`; médico activo sin especialidades → `422`.

## CU-11 Gestionar usuarios
- **Actor:** Admin
- **Flujo principal:** busca, crea, edita y activa/desactiva usuarios; al desactivar se revocan sus tokens.
- **Flujos alternativos:** intenta desactivarse a sí mismo → `422`.

## CU-12 Supervisar sistema
- **Actor:** Admin
- **Flujo principal:** consulta indicadores por rango de fechas, ocupación por médico y listado global de citas con filtros.
