import dayjs from 'dayjs';
import utc from 'dayjs/plugin/utc';
import timezone from 'dayjs/plugin/timezone';
import 'dayjs/locale/es';

dayjs.extend(utc);
dayjs.extend(timezone);
dayjs.locale('es');

export const TIMEZONE = 'America/Guayaquil';
let activeTimezone = TIMEZONE;
dayjs.tz.setDefault(activeTimezone);

export const getSystemTimezone = () => activeTimezone;
export const setSystemTimezone = (tz) => {
  activeTimezone = tz || TIMEZONE;
  dayjs.tz.setDefault(activeTimezone);
};
export const toSystemDayjs = (value) =>
  value ? dayjs(value).tz(activeTimezone) : dayjs().tz(activeTimezone);

export const now = () => toSystemDayjs();
export const today = () => now().format('YYYY-MM-DD');
export const maxBookingDate = (days = 60) => now().add(days, 'day').format('YYYY-MM-DD');
export const date = (value, format = 'D MMM YYYY · HH:mm') =>
  value ? toSystemDayjs(value).format(format) : '—';
export const localDateTimeToISO = (value) => dayjs.tz(value, activeTimezone).format();
export const weekdays = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
export { dayjs };
