export function scheduleConflict(values, rows, editingId) {
  if (values.start_time >= values.end_time)
    return 'La hora final debe ser posterior a la hora inicial.';
  if (
    rows.some(
      (row) =>
        row.id !== editingId &&
        Number(row.weekday) === Number(values.weekday) &&
        values.start_time < row.end_time &&
        values.end_time > row.start_time,
    )
  )
    return 'Esta franja se solapa con otro horario del mismo día.';
  return null;
}
