import { fail, ok, type Result } from '@/domain/shared/result';
import type { ApiClient } from './api-client';
import { reviveBookingView, type BookingViewDto } from './revive';

const MAX_REMEMBERED = 5_000;

/**
 * La API identifica las reservas por **folio** (`/bookings/{folio}/accept`), pero los casos de uso reciben el
 * `bookingId`. Este índice recuerda la relación cada vez que se lee una reserva (la pantalla que muestra el botón
 * siempre la leyó antes) y, si no la conoce (otro proceso, reinicio), la busca en los listados de la propia persona.
 *
 * Es solo una ayuda para armar la URL: la API autoriza cada llamada con el token y el folio, así que conocer una
 * relación id → folio no da acceso a nada.
 */
export class BookingFolioIndex {
  private readonly folios = new Map<string, string>();

  remember(bookingId: string, folio: string): void {
    this.folios.delete(bookingId); // se reinserta como el más reciente
    this.folios.set(bookingId, folio);
    if (this.folios.size > MAX_REMEMBERED) {
      const oldest = this.folios.keys().next().value;
      if (oldest !== undefined) this.folios.delete(oldest);
    }
  }

  recall(bookingId: string): string | undefined {
    return this.folios.get(bookingId);
  }

  /** Folio de una reserva: del índice o, si falta, de `GET /bookings` y luego `GET /admin/bookings`. */
  async resolve(client: ApiClient, bookingId: string): Promise<Result<string>> {
    const known = this.recall(bookingId);
    if (known) return ok(known);

    for (const [path, query] of [
      ['/bookings', undefined],
      ['/admin/bookings', { limit: 500 }],
    ] as const) {
      const listed = await client.request<BookingViewDto[]>('GET', path, query ? { query } : {});
      // Un 403 (p. ej. el administrador en /bookings) no es un fallo: se prueba el siguiente listado.
      if (!listed.ok) continue;
      for (const dto of listed.value) this.remember(dto.booking.id, dto.booking.folio);
      const found = this.recall(bookingId);
      if (found) return ok(found);
    }
    return fail('not_found', 'La reserva no existe');
  }
}

/** Reserva (con sus personas) tal como la entrega la API, ya reconstruida. */
export const bookingViewFrom = (index: BookingFolioIndex, dto: BookingViewDto) => {
  const view = reviveBookingView(dto);
  index.remember(view.booking.id, view.booking.props.folio);
  return view;
};
