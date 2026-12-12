'use client';

import { ChevronDown } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useId, type ReactNode } from 'react';
import { cn } from '@/components/ui/cn';
import { FieldHint } from '@/components/ui/field';
import type { Rating } from '@/domain/seo/analysis/types';
import type { ErrorCode } from '@/domain/shared/errors';
import { RATING_COLOR } from './length-meter';

/** Sección plegable del editor SEO, con un punto de estado opcional en el encabezado. */
export function EditorSection({
  title,
  description,
  status,
  defaultOpen = false,
  children,
}: {
  title: string;
  description?: string;
  status?: Rating | null;
  defaultOpen?: boolean;
  children: ReactNode;
}) {
  return (
    <details
      open={defaultOpen}
      className="group/section rounded-2xl border border-line bg-white shadow-xs open:shadow-sm"
    >
      <summary className="flex cursor-pointer list-none items-center gap-3 rounded-2xl px-4 py-3.5 focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none [&::-webkit-details-marker]:hidden">
        {status !== undefined && (
          <span
            aria-hidden="true"
            className={cn(
              'size-2.5 shrink-0 rounded-full',
              status ? RATING_COLOR[status] : 'bg-stone/30',
            )}
          />
        )}
        <span className="min-w-0 flex-1">
          <span className="block text-sm font-semibold text-ink">{title}</span>
          {description && <span className="block text-xs text-stone">{description}</span>}
        </span>
        <ChevronDown
          aria-hidden="true"
          className="size-4 shrink-0 text-stone transition-transform group-open/section:rotate-180"
        />
      </summary>
      <div className="space-y-5 border-t border-line px-4 pt-4 pb-5">{children}</div>
    </details>
  );
}

/** Casilla con etiqueta y ayuda (nativa: accesible por teclado sin trucos). */
export function CheckboxField({
  label,
  hint,
  checked,
  onChange,
  disabled = false,
}: {
  label: string;
  hint?: string;
  checked: boolean;
  onChange: (checked: boolean) => void;
  disabled?: boolean;
}) {
  const id = useId();
  return (
    <div className={cn('flex gap-3', disabled && 'opacity-60')}>
      <input
        id={id}
        type="checkbox"
        checked={checked}
        disabled={disabled}
        onChange={(event) => onChange(event.target.checked)}
        className="mt-0.5 size-4 shrink-0 rounded border-line accent-brand-700"
      />
      <div>
        <label htmlFor={id} className="text-sm font-medium text-ink">
          {label}
        </label>
        {hint && <FieldHint className="mt-0.5">{hint}</FieldHint>}
      </div>
    </div>
  );
}

/** Mensaje de un error de la acción: el motivo de la API si tiene texto propio; si no, el del código. */
export function useErrorMessage() {
  const seo = useTranslations('seo.errors');
  const errors = useTranslations('errors');
  return (code: ErrorCode, reason?: string | null): string => {
    const key = reason as Parameters<typeof seo>[0];
    if (reason && seo.has(key)) return seo(key);
    return errors(code);
  };
}
