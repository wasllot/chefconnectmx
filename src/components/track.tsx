'use client';

import { useEffect, type AnchorHTMLAttributes } from 'react';
import { track, type AnalyticsEvent } from '@/lib/analytics';

type Params = Readonly<Record<string, string | number>>;

/**
 * Dispara un evento de conversión una vez al montarse. Con `dedupeKey` no se repite aunque se recargue la página
 * (p. ej. el pago exitoso se cuenta una sola vez por folio).
 */
export function TrackEvent({
  name,
  params,
  dedupeKey,
}: {
  name: AnalyticsEvent;
  params?: Params;
  dedupeKey?: string;
}) {
  useEffect(() => {
    if (dedupeKey) {
      const key = `cc-event:${name}:${dedupeKey}`;
      try {
        if (window.sessionStorage.getItem(key)) return;
        window.sessionStorage.setItem(key, '1');
      } catch {
        // sin almacenamiento: se cuenta de todos modos
      }
    }
    track(name, params);
    // eslint-disable-next-line react-hooks/exhaustive-deps -- debe dispararse una sola vez por montaje
  }, []);
  return null;
}

/** Enlace que mide un clic (pago, WhatsApp…) sin cambiar su comportamiento. */
export function TrackedLink({
  event,
  params,
  ...anchor
}: AnchorHTMLAttributes<HTMLAnchorElement> & { event: AnalyticsEvent; params?: Params }) {
  return (
    <a
      {...anchor}
      onClick={(clickEvent) => {
        track(event, params);
        anchor.onClick?.(clickEvent);
      }}
    />
  );
}
