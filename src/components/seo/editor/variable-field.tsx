'use client';

import { useTranslations } from 'next-intl';
import { useId, useRef, type ReactNode } from 'react';
import { cn } from '@/components/ui/cn';
import { FieldHint, Input, Label, Textarea } from '@/components/ui/field';
import type { TemplateVariable } from '@/domain/seo/templates';

/**
 * Campo de texto con fichas para insertar variables de plantilla (`%%title%%`, `%%sep%%`…) donde está el cursor. Vacío
 * = se usa la plantilla del tipo; el texto de ejemplo muestra lo que saldría.
 */
export function VariableField({
  label,
  value,
  onChange,
  variables,
  placeholder,
  multiline = false,
  maxLength,
  hint,
  meter,
  name,
}: {
  label: string;
  value: string;
  onChange: (value: string) => void;
  variables: readonly TemplateVariable[];
  placeholder?: string;
  multiline?: boolean;
  maxLength?: number;
  hint?: ReactNode;
  /** Medidor de longitud/ancho debajo del campo. */
  meter?: ReactNode;
  name?: string;
}) {
  const t = useTranslations('seo.editor');
  const tv = useTranslations('seo.variables');
  const id = useId();
  const ref = useRef<HTMLInputElement & HTMLTextAreaElement>(null);

  const insert = (variable: TemplateVariable) => {
    const token = `%%${variable}%%`;
    const element = ref.current;
    const start = element?.selectionStart ?? value.length;
    const end = element?.selectionEnd ?? value.length;
    const before = value.slice(0, start);
    const after = value.slice(end);
    const spaceBefore = before && !/\s$/.test(before) ? ' ' : '';
    const spaceAfter = after && !/^\s/.test(after) ? ' ' : '';
    const next = `${before}${spaceBefore}${token}${spaceAfter}${after}`;
    onChange(maxLength ? next.slice(0, maxLength) : next);
    requestAnimationFrame(() => {
      const caret = before.length + spaceBefore.length + token.length;
      element?.focus();
      element?.setSelectionRange(caret, caret);
    });
  };

  const common = {
    id,
    name,
    value,
    placeholder,
    maxLength,
    onChange: (event: { target: { value: string } }) => onChange(event.target.value),
  };

  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      {multiline ? (
        <Textarea ref={ref} rows={3} {...common} className="min-h-24 resize-y" />
      ) : (
        <Input ref={ref} {...common} />
      )}
      {meter}
      <div
        className="mt-2 flex flex-wrap items-center gap-1.5"
        role="group"
        aria-label={t('insertVariable')}
      >
        {variables.map((variable) => (
          <button
            key={variable}
            type="button"
            onClick={() => insert(variable)}
            title={tv(`${variable}.hint`)}
            className={cn(
              'inline-flex min-h-7 items-center gap-1 rounded-full border border-line bg-white px-2.5 text-[0.6875rem] font-medium text-stone transition-colors',
              'hover:border-brand-300 hover:bg-brand-50 hover:text-ink focus-visible:ring-2 focus-visible:ring-brand-700 focus-visible:outline-none',
            )}
          >
            <span aria-hidden="true" className="text-brand-700">
              +
            </span>
            {tv(`${variable}.label`)}
          </button>
        ))}
      </div>
      {hint && <FieldHint>{hint}</FieldHint>}
    </div>
  );
}
