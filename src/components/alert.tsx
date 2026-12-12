import type { ReactNode } from 'react';

/** Estados de 02 §6.4 sobre claro (todos ≥ 4.5:1 sobre el fondo del aviso). */
const TONES = {
  error: 'border-danger/30 bg-white text-danger',
  success: 'border-success/30 bg-white text-success',
  info: 'border-info/30 bg-white text-info',
  warning: 'border-warning/35 bg-white text-warning',
} as const;

export function Alert({
  tone = 'info',
  children,
}: {
  tone?: keyof typeof TONES;
  children: ReactNode;
}) {
  return (
    <div
      role={tone === 'error' ? 'alert' : 'status'}
      className={`rounded-md border border-l-4 px-4 py-3 text-sm leading-relaxed ${TONES[tone]}`}
    >
      {children}
    </div>
  );
}
