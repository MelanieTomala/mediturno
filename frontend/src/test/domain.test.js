import { describe, expect, it } from 'vitest';
import { date, localDateTimeToISO } from '@/lib/dates';
import { parseApiError } from '@/lib/errors';
import { scheduleConflict } from '@/features/schedules/rules';

describe('Ecuador dates', () => {
  it('renders UTC dates in Ecuador even when the browser is elsewhere', () => {
    expect(date('2026-12-08T02:00:00Z', 'YYYY-MM-DD HH:mm')).toBe('2026-12-07 21:00');
    expect(localDateTimeToISO('2026-12-07T08:00')).toBe('2026-12-07T08:00:00-05:00');
  });
});
describe('Weekly schedule overlap', () => {
  const rows = [{ id: 1, weekday: 1, start_time: '08:00', end_time: '12:00' }];
  it('rejects intersections but permits contiguous intervals and different days', () => {
    expect(scheduleConflict({ weekday: 1, start_time: '11:00', end_time: '13:00' }, rows)).toMatch(
      'solapa',
    );
    expect(
      scheduleConflict({ weekday: 1, start_time: '12:00', end_time: '13:00' }, rows),
    ).toBeNull();
    expect(
      scheduleConflict({ weekday: 2, start_time: '08:00', end_time: '12:00' }, rows),
    ).toBeNull();
    expect(
      scheduleConflict({ weekday: 1, start_time: '08:00', end_time: '12:00' }, rows, 1),
    ).toBeNull();
  });
  it('rejects reversed intervals', () => {
    expect(scheduleConflict({ start_time: '12:00', end_time: '08:00' }, [])).toMatch('posterior');
  });
});
it('preserves structured schedule conflicts and server field errors', () => {
  const error = {
    response: {
      status: 409,
      data: {
        code: 'SCHEDULE_CONFLICT',
        errors: { starts_at: ['Horario ocupado'] },
        conflicts: [{ id: 120 }],
      },
    },
  };
  const calls = [];
  const parsed = parseApiError(error, (...args) => calls.push(args));
  expect(parsed.conflicts).toEqual([{ id: 120 }]);
  expect(calls).toEqual([['starts_at', { type: 'server', message: 'Horario ocupado' }]]);
});
