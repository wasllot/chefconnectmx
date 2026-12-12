import type { Booking } from '@/domain/booking/booking';
import type { AllyType } from '@/domain/ally/ally-type';
import type { Locale, LocalizedText } from '@/domain/shared/types';

/** Reserva con los datos de las personas involucradas, lista para notificar o mostrar. */
export interface BookingView {
  readonly booking: Booking;
  readonly diner: {
    readonly id: string;
    readonly fullName: string;
    readonly email: string;
    readonly phone: string;
    readonly locale: Locale;
  };
  readonly ally: {
    readonly id: string;
    readonly userId: string;
    readonly displayName: string;
    readonly slug: string;
    readonly type: AllyType;
    readonly email: string;
    readonly locale: Locale;
  };
  readonly package: { readonly id: string; readonly name: LocalizedText };
  readonly zone: { readonly id: string; readonly slug: string; readonly name: string };
}

/** Lado de lectura de reservas (consultas para pantallas y correos; no modifican nada). */
export interface BookingQueries {
  getViewByFolio(folio: string): Promise<BookingView | null>;
  listForDiner(dinerId: string): Promise<readonly BookingView[]>;
  listForAllyUser(allyUserId: string): Promise<readonly BookingView[]>;
  /** ¿El comensal ya calificó esta reserva? */
  hasReview(bookingId: string): Promise<boolean>;
}
