const messages = {
  SLOT_TAKEN: 'Otra persona reservó ese horario. Selecciona uno de los horarios actualizados.',
  PATIENT_OVERLAP: 'Ya tienes una cita a esa hora. Elige otro horario.',
  SLOT_BLOCKED: 'El médico bloqueó ese horario. Selecciona otro turno.',
  SCHEDULE_CONFLICT: 'Hay citas confirmadas que entran en conflicto con este cambio.',
  CANCELLATION_WINDOW_CLOSED:
    'Solo puedes cancelar o reprogramar con al menos 2 horas de anticipación.',
  INVALID_STATUS_TRANSITION: 'La cita ya no permite ese cambio de estado.',
  USER_INACTIVE: 'Tu cuenta está inactiva. Comunícate con administración.',
  SPECIALTY_INACTIVE: 'Esta especialidad ya no está disponible para reservas.',
  TENANT_REQUIRED: 'No se pudo identificar la clínica solicitada. Selecciona una clínica válida.',
  TENANT_NOT_FOUND: 'No encontramos la clínica solicitada. Verifica la dirección o elige otra.',
  TENANT_SUSPENDED: 'Esta clínica se encuentra suspendida temporalmente. Comunícate con soporte.',
  TENANT_MISMATCH: 'Tu sesión pertenece a otra clínica. Inicia sesión nuevamente en esta clínica.',
};
export function parseApiError(error, setError) {
  const body = error?.response?.data;
  const fields = body?.errors || {};
  Object.entries(fields).forEach(([field, errors]) =>
    setError?.(field, { type: 'server', message: Array.isArray(errors) ? errors[0] : errors }),
  );
  return {
    message:
      messages[body?.code] ||
      (error?.response?.status === 429
        ? 'Demasiados intentos. Espera un minuto e inténtalo de nuevo.'
        : error?.response?.status === 401
          ? 'Correo o contraseña incorrectos, o sesión vencida.'
          : error?.response?.status === 403
            ? 'No tienes permiso para realizar esta acción.'
            : error?.response?.status === 404
              ? 'No encontramos el recurso solicitado.'
              : body?.message || 'No se pudo conectar con el servidor. Inténtalo de nuevo.'),
    fields,
    code: body?.code,
    conflicts: body?.conflicts || [],
  };
}
