import { USE_TEMP_MOCKS } from '../services/apiClient.js';

/** Umbral de "en línea": heartbeat cada 15 s (P-11); se tolera hasta 5 min como la API. */
export const ONLINE_THRESHOLD_MS = 5 * 60 * 1000;

/**
 * Los JSON temporales tienen marcas de tiempo fijas; para que el estado "en línea"
 * sea coherente en modo demo se usa la hora de captura de esos datos.
 */
const MOCK_REFERENCE_NOW = new Date('2026-12-09T18:24:30');

export function referenceNow() {
  return USE_TEMP_MOCKS ? MOCK_REFERENCE_NOW : new Date();
}

export function parseSqlDate(value) {
  if (!value) return null;
  const d = new Date(String(value).replace(' ', 'T'));
  return Number.isNaN(d.getTime()) ? null : d;
}

export function isOnline(heartbeat, now = referenceNow(), segundosDesdeHeartbeat = undefined) {
  if (segundosDesdeHeartbeat !== undefined && segundosDesdeHeartbeat !== null) {
    return Number(segundosDesdeHeartbeat) <= ONLINE_THRESHOLD_MS / 1000;
  }
  const d = parseSqlDate(heartbeat);
  return d ? now.getTime() - d.getTime() <= ONLINE_THRESHOLD_MS : false;
}

export function relativeFrom(value, now = referenceNow(), segundosDesdeHeartbeat = undefined) {
  let diff;
  if (segundosDesdeHeartbeat !== undefined && segundosDesdeHeartbeat !== null) {
    diff = Math.max(0, Math.round(Number(segundosDesdeHeartbeat)));
  } else {
    const d = parseSqlDate(value);
    if (!d) return 'Sin reporte';
    diff = Math.max(0, Math.round((now.getTime() - d.getTime()) / 1000));
  }
  if (diff < 60) return `hace ${diff} s`;
  if (diff < 3600) return `hace ${Math.round(diff / 60)} min`;
  if (diff < 86400) return `hace ${Math.round(diff / 3600)} h`;
  return `hace ${Math.round(diff / 86400)} d`;
}

export function formatSeconds(totalSeconds) {
  if (totalSeconds === null || totalSeconds === undefined) return '—';
  const s = Math.round(Number(totalSeconds));
  if (s < 60) return `${s} s`;
  const m = Math.floor(s / 60);
  const rest = s % 60;
  return rest ? `${m} min ${rest} s` : `${m} min`;
}

export const DAYS = [
  { id: 'Monday', short: 'Lun', label: 'Lunes' },
  { id: 'Tuesday', short: 'Mar', label: 'Martes' },
  { id: 'Wednesday', short: 'Mié', label: 'Miércoles' },
  { id: 'Thursday', short: 'Jue', label: 'Jueves' },
  { id: 'Friday', short: 'Vie', label: 'Viernes' },
  { id: 'Saturday', short: 'Sáb', label: 'Sábado' },
  { id: 'Sunday', short: 'Dom', label: 'Domingo' },
];

export const DAY_LABEL = Object.fromEntries(DAYS.map((d) => [d.id, d.label]));
export const DAY_SHORT = Object.fromEntries(DAYS.map((d) => [d.id, d.short]));
