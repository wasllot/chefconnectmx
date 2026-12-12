import type { BookingView } from '@/application/read-models/booking-view';
import { Money } from '@/domain/shared/money';
import { aBooking, IDS } from './builders';

export interface RecordedCall {
  readonly method: string;
  /** Ruta sin el origen ni el prefijo `/api/v1`, p. ej. `/bookings/CCMX-1`. */
  readonly path: string;
  readonly query: URLSearchParams;
  readonly headers: Headers;
  /** Cuerpo JSON ya interpretado (`undefined` si no hubo). */
  readonly json: unknown;
  /** Cuerpo multipart (`null` si no hubo). */
  readonly form: FormData | null;
}

export type Responder = (call: RecordedCall) => Response | Promise<Response>;

/** `{ data }` con el estado indicado: así responde la API ante un éxito. */
export const okData = (data: unknown, status = 200): Response =>
  Response.json({ data }, { status });

/** `{ error: { code, message, details } }`: así responde la API ante un fallo. */
export const errorBody = (
  status: number,
  code: string,
  message = 'mensaje de la API',
  details: Record<string, unknown> = {},
): Response => Response.json({ error: { code, message, details } }, { status });

/**
 * `fetch` falso de la API: se registran las rutas que una prueba espera (`on('GET /bookings', …)`) y cada llamada
 * queda anotada en `calls`. Una ruta sin registrar falla (como un servidor caído), para no ocultar llamadas de más.
 */
export class FakeApi {
  readonly calls: RecordedCall[] = [];
  private readonly routes = new Map<string, Responder>();

  readonly fetch = (async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = new URL(String(input));
    const method = (init?.method ?? 'GET').toUpperCase();
    const body = init?.body;
    const call: RecordedCall = {
      method,
      path: url.pathname.replace(/^\/api\/v1/, ''),
      query: url.searchParams,
      headers: new Headers(init?.headers),
      json: typeof body === 'string' ? JSON.parse(body) : undefined,
      form: body instanceof FormData ? body : null,
    };
    this.calls.push(call);
    const responder = this.routes.get(`${method} ${call.path}`);
    if (!responder) throw new Error(`Sin ruta simulada: ${method} ${call.path}`);
    // Respeta el límite de tiempo como lo haría un `fetch` real.
    const signal = init?.signal;
    const answered = Promise.resolve(responder(call));
    if (!signal) return answered;
    return Promise.race([
      answered,
      new Promise<Response>((_, reject) => {
        const abort = () => reject(signal.reason);
        if (signal.aborted) abort();
        else signal.addEventListener('abort', abort, { once: true });
      }),
    ]);
  }) as typeof fetch;

  /** Registra la respuesta de una ruta (`'GET /bookings'`). Una `Response` fija se clona en cada llamada. */
  on(route: string, respond: Responder | Response): this {
    this.routes.set(route, typeof respond === 'function' ? respond : () => respond.clone());
    return this;
  }

  /** Llamadas hechas a una ruta. */
  callsTo(route: string): RecordedCall[] {
    return this.calls.filter((call) => `${call.method} ${call.path}` === route);
  }
}

export const fakeToken =
  (token: string | null = 'token-de-prueba') =>
  async () =>
    token;

// ---- Datos de ejemplo ------------------------------------------------------------------------

/** Reserva con las personas involucradas, como la entrega el lector de reservas. */
export function aBookingView(overrides: Partial<BookingView> = {}): BookingView {
  return {
    booking: aBooking({
      status: 'accepted',
      checkoutUrl: 'https://pago.example.com/x',
      cancellation: {
        kind: 'refund',
        party: 'diner',
        tier: 'partial',
        refund: Money.pesos(2500),
        retained: Money.pesos(2500),
        commission: Money.pesos(450),
        allyPayout: Money.pesos(2050),
        allyCharge: Money.ZERO,
        gatewayFeeBearer: 'diner',
        offerAlternativeAlly: false,
      },
      rescheduleUntil: new Date('2027-07-10T18:00:00.000Z'),
    }),
    diner: {
      id: IDS.diner,
      fullName: 'Carla Comensal',
      email: 'carla@example.com',
      phone: '3221234567',
      locale: 'es',
    },
    ally: {
      id: IDS.ally,
      userId: '00000000-0000-4000-8000-0000000000a2',
      displayName: 'Mariana Chef',
      slug: 'mariana-chef',
      type: 'chef',
      email: 'mariana@example.com',
      locale: 'es',
    },
    package: { id: IDS.package, name: { es: 'Menú VIP', en: 'VIP menu' } },
    zone: { id: IDS.zone, slug: 'sayulita', name: 'Sayulita' },
    ...overrides,
  };
}

/** La reserva tal como viaja por la API: `Booking` → su `props`, `Money` → centavos, `Date` → ISO. */
export const toBookingViewDto = (view: BookingView) =>
  JSON.parse(JSON.stringify({ ...view, booking: view.booking.props })) as Record<
    string,
    unknown
  > & {
    booking: Record<string, unknown>;
  };
