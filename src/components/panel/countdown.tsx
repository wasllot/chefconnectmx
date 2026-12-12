'use client';

import { Hourglass } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useEffect, useState } from 'react';
import { cn } from '@/components/ui/cn';

/**
 * Cuenta regresiva hasta un plazo (aceptar o pagar). Cambia de tono al acercarse: más de 6 h tranquila, menos de 6 h
 * aviso, menos de 1 h urgente, vencida. Se actualiza cada 30 s; el texto completo queda en `title` y para lectores
 * de pantalla se anuncia solo al cargar (no en cada tic).
 */
export function Countdown({
  deadline,
  now: serverNow,
  label,
  className,
}: {
  /** ISO del plazo. */
  deadline: string;
  /** ISO de «ahora» en el servidor (evita diferencias de hidratación). */
  now: string;
  label?: string;
  className?: string;
}) {
  const t = useTranslations('panel.countdown');
  const target = new Date(deadline).getTime();
  const [now, setNow] = useState(() => new Date(serverNow).getTime());

  useEffect(() => {
    // Ajusta el desfase entre el reloj del servidor y el del navegador una sola vez.
    const offset = new Date(serverNow).getTime() - Date.now();
    const tick = () => setNow(Date.now() + offset);
    const id = window.setInterval(tick, 30_000);
    return () => window.clearInterval(id);
  }, [serverNow]);

  const remaining = target - now;
  const minutes = Math.max(0, Math.floor(remaining / 60_000));
  const hours = Math.floor(minutes / 60);
  const days = Math.floor(hours / 24);
  const text =
    remaining <= 0
      ? t('expired')
      : days >= 2
        ? t('days', { days, hours: hours % 24 })
        : hours >= 1
          ? t('hours', { hours, minutes: minutes % 60 })
          : t('minutes', { minutes: Math.max(1, minutes) });
  const tone =
    remaining <= 0
      ? 'bg-stone/10 text-stone'
      : remaining < 3_600_000
        ? 'bg-danger text-white'
        : remaining < 6 * 3_600_000
          ? 'bg-warning/12 text-warning'
          : 'bg-success/10 text-success';

  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold tabular-nums',
        tone,
        className,
      )}
    >
      <Hourglass className="size-3.5" aria-hidden="true" />
      {label && <span className="sr-only">{label}: </span>}
      <span suppressHydrationWarning>{text}</span>
    </span>
  );
}
