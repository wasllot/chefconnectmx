'use client';

import { useLocale, useTranslations } from 'next-intl';
import { useSearchParams } from 'next/navigation';
import { useEffect, useRef } from 'react';
import { toast, Toaster } from 'sonner';
import { ERROR_CODES, type ErrorCode } from '@/domain/shared/errors';
import { Money } from '@/domain/shared/money';

/** Claves de éxito que las acciones del panel ponen en `?ok=` (cualquier otra se ignora). */
export const FLASH_KEYS = [
  'done',
  'saved',
  'archived',
  'unpublished',
  'payout',
  'published',
  'unpublishedOk',
  'uploaded',
  'removed',
  'accepted',
  'rejected',
  'role',
] as const;
type FlashKey = (typeof FLASH_KEYS)[number];

/** Avisos que conviene leer con calma (no se van solos tan rápido). */
const WARNINGS: readonly FlashKey[] = ['unpublished'];

/** Contenedor de avisos (sonner) con la marca: tarjeta blanca, filete y acento de estado. */
export function PanelToaster() {
  return (
    <Toaster
      position="bottom-right"
      closeButton
      offset={{ bottom: 88, right: 16 }}
      mobileOffset={{ bottom: 88 }}
      toastOptions={{ classNames: { toast: 'panel-toast', title: 'panel-toast-title' } }}
    />
  );
}

/**
 * Convierte el resultado de una Server Action (`?ok=<clave>` o `?error=<código>`, convención del proyecto) en un aviso
 * accesible y limpia la URL sin recargar. Solo muestra claves de la lista y códigos de error conocidos: nunca texto
 * que venga en la URL.
 */
export function PanelFlash() {
  const t = useTranslations('panel.flash');
  const errors = useTranslations('errors');
  const locale = useLocale() as 'es' | 'en';
  const params = useSearchParams();
  const shown = useRef<string | null>(null);

  useEffect(() => {
    const ok = params.get('ok');
    const error = params.get('error');
    const signature = `${ok ?? ''}|${error ?? ''}|${params.get('net') ?? ''}`;
    if ((!ok && !error) || shown.current === signature) return;
    shown.current = signature;

    const key = FLASH_KEYS.find((k) => k === ok);
    if (key) {
      const net = params.get('net');
      const message =
        key === 'done' && net && /^\d{1,12}$/.test(net)
          ? t('registered', { amount: Money.fromCents(Number(net)).format(locale) })
          : t(key);
      if (WARNINGS.includes(key)) toast.warning(message, { duration: 12_000 });
      else toast.success(message);
    }
    const code = ERROR_CODES.find((c): c is ErrorCode => c === error);
    if (code) toast.error(errors(code), { duration: 10_000 });

    const url = new URL(window.location.href);
    for (const name of ['ok', 'error', 'net', 'result']) url.searchParams.delete(name);
    window.history.replaceState(window.history.state, '', url);
  }, [params, t, errors, locale]);

  return null;
}
