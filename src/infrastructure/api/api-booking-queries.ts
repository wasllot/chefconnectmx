import type { BookingQueries, BookingView } from '@/application/read-models/booking-view';
import type { ApiClient } from './api-client';
import { bookingViewFrom, type BookingFolioIndex } from './booking-refs';
import type { BookingViewDto } from './revive';

/** `GET /bookings/{folio}`: la reserva y si el comensal ya la calificó. */
interface BookingDetailDto {
  readonly view: BookingViewDto;
  readonly hasReview: boolean;
}

/** `hasReview` llega junto con la reserva; la pantalla lo pregunta justo después de leerla. */
const REVIEW_FLAG_TTL_MS = 15_000;

/**
 * Lectura de reservas vía API. La persona sale del token: `listForDiner` y `listForAllyUser` son el mismo
 * `GET /bookings` (la API responde según el rol) y sus argumentos solo existían para la consulta SQL.
 */
export class ApiBookingQueries implements BookingQueries {
  /** `hasReview` por (token, reserva): nunca se comparte entre personas. */
  private readonly reviewFlags = new Map<
    string,
    { readonly value: boolean; readonly at: number }
  >();

  constructor(
    private readonly client: ApiClient,
    private readonly index: BookingFolioIndex,
    private readonly now: () => number = Date.now,
  ) {}

  async getViewByFolio(folio: string): Promise<BookingView | null> {
    const detail = await this.client.readOrNull<BookingDetailDto>(
      `/bookings/${encodeURIComponent(folio)}`,
    );
    if (!detail) return null;
    const view = bookingViewFrom(this.index, detail.view);
    await this.rememberReviewFlag(view.booking.id, detail.hasReview);
    return view;
  }

  async listForDiner(_dinerId: string): Promise<readonly BookingView[]> {
    return this.list('/bookings');
  }

  async listForAllyUser(_allyUserId: string): Promise<readonly BookingView[]> {
    return this.list('/bookings');
  }

  async hasReview(bookingId: string): Promise<boolean> {
    const cached = this.reviewFlags.get(await this.flagKey(bookingId));
    if (cached && this.now() - cached.at <= REVIEW_FLAG_TTL_MS) return cached.value;

    const resolved = await this.index.resolve(this.client, bookingId);
    // Una reserva que la persona no ve no puede tener "su" reseña.
    if (!resolved.ok) return false;
    const detail = await this.client.readOrNull<BookingDetailDto>(
      `/bookings/${encodeURIComponent(resolved.value)}`,
    );
    return detail?.hasReview ?? false;
  }

  private async list(path: string): Promise<readonly BookingView[]> {
    const data = await this.client.read<BookingViewDto[]>(path);
    return data.map((dto) => bookingViewFrom(this.index, dto));
  }

  private async flagKey(bookingId: string): Promise<string> {
    return `${await this.client.currentToken()}|${bookingId}`;
  }

  private async rememberReviewFlag(bookingId: string, value: boolean): Promise<void> {
    if (this.reviewFlags.size > 500) this.reviewFlags.clear();
    this.reviewFlags.set(await this.flagKey(bookingId), { value, at: this.now() });
  }
}
