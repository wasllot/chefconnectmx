import { expect, type APIRequestContext } from '@playwright/test';
import { DEMO_PASSWORD, E2E } from './env';

/**
 * Llamadas directas a la API de E2E con el `request` de Playwright: lo que en producción no tiene pantalla (el pago
 * simulado de `/api/v1/dev/*`) y las consultas para preparar o verificar una prueba.
 */
const url = (route: string) => `${E2E.apiUrl}/api/v1${route}`;
const headers = (token?: string) => ({
  Accept: 'application/json',
  ...(token ? { Authorization: `Bearer ${token}` } : {}),
});

export async function apiGet<T>(
  request: APIRequestContext,
  route: string,
  token?: string,
): Promise<T> {
  const response = await request.get(url(route), { headers: headers(token) });
  expect(response.status(), `GET ${route}`).toBe(200);
  return ((await response.json()) as { data: T }).data;
}

export async function apiPost(
  request: APIRequestContext,
  route: string,
  data: unknown,
  token?: string,
): Promise<{ status: number; body: { data?: unknown; error?: { code: string } } }> {
  const response = await request.post(url(route), { headers: headers(token), data });
  return { status: response.status(), body: await response.json() };
}

/** Token de Sanctum de una cuenta (por omisión con la contraseña de demostración). */
export async function apiToken(
  request: APIRequestContext,
  email: string,
  password = DEMO_PASSWORD,
): Promise<string> {
  const { status, body } = await apiPost(request, '/auth/login', { email, password });
  expect(status, `login de ${email}`).toBe(200);
  return (body.data as { token: string }).token;
}

/** Disponibilidad pública de un aliado (`GET /allies/{id}/availability`, docs/API-F5-OPERACION.md). */
export interface Availability {
  readonly timezone: string;
  readonly from: string;
  readonly to: string;
  readonly earliestStartsAt: string;
  readonly windows: readonly { isoWeekday: number; start: string; end: string }[];
  readonly blockedDates: readonly string[];
  readonly busy: readonly { startsAt: string; endsAt: string }[];
  readonly fullWeeks: readonly string[];
}

const minutes = (hhmm: string) => {
  const [h, m] = hhmm.split(':').map(Number);
  return (h ?? 0) * 60 + (m ?? 0);
};
const addDays = (date: string, days: number) =>
  new Date(Date.parse(`${date}T00:00:00Z`) + days * 86_400_000).toISOString().slice(0, 10);
const isoWeekday = (date: string) => new Date(`${date}T00:00:00Z`).getUTCDay() || 7;

/**
 * Primera fecha (desde `from + skipDays`) en que el aliado atiende a la hora pedida: día con horario, no bloqueado, semana
 * sin cupo lleno, después de la anticipación mínima y sin empalmar con otro evento. Hora local de México (UTC−6, sin
 * horario de verano desde 2022).
 */
export function pickSlot(
  availability: Availability,
  durationMinutes: number,
  skipDays = 0,
  time = '19:00',
): { date: string; time: string } {
  for (
    let date = addDays(availability.from, skipDays);
    date <= availability.to;
    date = addDays(date, 1)
  ) {
    const window = availability.windows.find((w) => w.isoWeekday === isoWeekday(date));
    if (!window || availability.blockedDates.includes(date)) continue;
    if (availability.fullWeeks.includes(addDays(date, 1 - isoWeekday(date)))) continue;
    if (
      minutes(time) < minutes(window.start) ||
      minutes(time) + durationMinutes > minutes(window.end)
    )
      continue;
    const startsAt = Date.parse(`${date}T${time}:00-06:00`);
    const endsAt = startsAt + durationMinutes * 60_000;
    if (startsAt < Date.parse(availability.earliestStartsAt)) continue;
    const taken = availability.busy.some(
      (b) => startsAt < Date.parse(b.endsAt) && Date.parse(b.startsAt) < endsAt,
    );
    if (!taken) return { date, time };
  }
  throw new Error(`Sin fecha disponible entre ${availability.from} y ${availability.to}`);
}
