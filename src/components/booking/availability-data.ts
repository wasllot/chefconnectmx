import type { AllyAvailability } from '@/domain/booking/operations';

/**
 * Disponibilidad tal como viaja del servidor al formulario (objeto plano: fechas como ISO). La página la arma con
 * `serializeAvailability` y el componente cliente la reconstruye con `reviveFormAvailability`.
 */
export interface FormAvailability extends Omit<AllyAvailability, 'earliestStartsAt' | 'busy'> {
  readonly earliestStartsAt: string;
  readonly busy: ReadonlyArray<{ readonly startsAt: string; readonly endsAt: string }>;
}

export const serializeAvailability = (availability: AllyAvailability): FormAvailability => ({
  ...availability,
  earliestStartsAt: availability.earliestStartsAt.toISOString(),
  busy: availability.busy.map((event) => ({
    startsAt: event.startsAt.toISOString(),
    endsAt: event.endsAt.toISOString(),
  })),
});

export const reviveFormAvailability = (availability: FormAvailability): AllyAvailability => ({
  ...availability,
  earliestStartsAt: new Date(availability.earliestStartsAt),
  busy: availability.busy.map((event) => ({
    startsAt: new Date(event.startsAt),
    endsAt: new Date(event.endsAt),
  })),
});
