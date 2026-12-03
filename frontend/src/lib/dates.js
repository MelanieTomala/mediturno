import dayjs from 'dayjs';
import utc from 'dayjs/plugin/utc';
import timezone from 'dayjs/plugin/timezone';
import 'dayjs/locale/es';

dayjs.extend(utc);
dayjs.extend(timezone);
dayjs.locale('es');
export const TIMEZONE = 'America/Guayaquil';
dayjs.tz.setDefault(TIMEZONE);
export const now = () => dayjs().tz(TIMEZONE);
export const today = () => now().format('YYYY-MM-DD');
export const maxBookingDate = () => now().add(60, 'day').format('YYYY-MM-DD');
export const date = (value, format = 'D MMM YYYY · HH:mm') =>
  value ? dayjs(value).tz(TIMEZONE).format(format) : '—';
export const localDateTimeToISO = (value) => dayjs.tz(value, TIMEZONE).format();
export const weekdays = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
export { dayjs };
