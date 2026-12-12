'use client';

import { useTranslations } from 'next-intl';
import { useId, useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader } from '@/components/ui/dialog';
import { FieldError, FieldHint, Input, Label } from '@/components/ui/field';
import { isSafeHref } from '@/web/cms/paths';

/** Lo que el diálogo sabe del enlace al abrirse. */
export interface LinkDialogInitial {
  /** Destino actual (vacío si es un enlace nuevo). */
  readonly href: string;
  /** `true`/`false` si el enlace ya existe (su `target`); `null` si es nuevo (se decide por el destino). */
  readonly newTab: boolean | null;
  /** No hay texto seleccionado: se pide el texto del enlace (si queda vacío, se usa el destino). */
  readonly needsText: boolean;
}

export interface LinkDialogResult {
  readonly href: string;
  readonly newTab: boolean;
  readonly text: string;
}

/** Abrir en otra pestaña solo aplica a páginas (no a correo, teléfono ni anclas de la misma página). */
const opensPage = (href: string) => !/^(mailto:|tel:|#)/i.test(href.trim());

/** Por omisión, los enlaces externos (https) se abren en otra pestaña y los del sitio en la misma. */
const defaultNewTab = (href: string) => /^https:/i.test(href.trim());

/**
 * Diálogo de enlace del texto enriquecido (reemplaza `window.prompt`): destino validado con `isSafeHref` (rutas del sitio,
 * `https:`, `mailto:` o `tel:`; nunca `http:`, `javascript:`…), opción de abrir en otra pestaña cuando el destino es una
 * página, texto del enlace si no había nada seleccionado y «Quitar enlace» si ya existía.
 */
export function LinkDialog({
  open,
  initial,
  onOpenChange,
  onSubmit,
  onRemove,
  onCloseAutoFocus,
}: {
  open: boolean;
  initial: LinkDialogInitial;
  onOpenChange: (open: boolean) => void;
  onSubmit: (result: LinkDialogResult) => void;
  onRemove: () => void;
  /** Al cerrarse, el foco vuelve al editor (y no al botón de la barra). */
  onCloseAutoFocus: () => void;
}) {
  const t = useTranslations('cms.richText.linkDialog');
  const close = useTranslations('cms.editor');
  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent
        closeLabel={close('close')}
        onCloseAutoFocus={(event) => {
          event.preventDefault();
          onCloseAutoFocus();
        }}
      >
        <DialogHeader
          title={initial.href ? t('editTitle') : t('title')}
          description={t('description')}
        />
        {/* Se vuelve a montar en cada apertura: arranca con los valores del enlace seleccionado. */}
        {open && (
          <LinkForm
            initial={initial}
            onSubmit={onSubmit}
            onRemove={onRemove}
            onCancel={() => onOpenChange(false)}
          />
        )}
      </DialogContent>
    </Dialog>
  );
}

function LinkForm({
  initial,
  onSubmit,
  onRemove,
  onCancel,
}: {
  initial: LinkDialogInitial;
  onSubmit: (result: LinkDialogResult) => void;
  onRemove: () => void;
  onCancel: () => void;
}) {
  const t = useTranslations('cms.richText.linkDialog');
  const id = useId();
  const [href, setHref] = useState(initial.href);
  const [text, setText] = useState('');
  // `null` = el usuario no lo ha tocado: sigue al destino (https → otra pestaña).
  const [newTab, setNewTab] = useState<boolean | null>(initial.newTab);
  const [error, setError] = useState<'required' | 'invalid' | null>(null);
  const effectiveNewTab = newTab ?? defaultNewTab(href);

  const submit = (event: FormEvent<HTMLFormElement>) => {
    event.preventDefault();
    // El editor visual escucha el teclado: el envío no debe llegar a sus atajos.
    event.stopPropagation();
    const value = href.trim();
    const problem = value === '' ? 'required' : isSafeHref(value) ? null : 'invalid';
    if (problem) {
      setError(problem);
      return;
    }
    onSubmit({ href: value, newTab: opensPage(value) && effectiveNewTab, text: text.trim() });
  };

  return (
    <form className="space-y-4" onSubmit={submit} noValidate>
      <div>
        <Label htmlFor={`${id}-href`}>{t('url')}</Label>
        <Input
          id={`${id}-href`}
          value={href}
          autoFocus
          inputMode="url"
          autoComplete="off"
          spellCheck={false}
          maxLength={2000}
          aria-invalid={error ? true : undefined}
          aria-describedby={`${id}-href-hint${error ? ` ${id}-href-error` : ''}`}
          onChange={(event) => {
            setHref(event.target.value);
            setError(null);
          }}
        />
        <FieldHint id={`${id}-href-hint`}>{t('urlHint')}</FieldHint>
        {error && <FieldError id={`${id}-href-error`}>{t(error)}</FieldError>}
      </div>
      {initial.needsText && (
        <div>
          <Label htmlFor={`${id}-text`}>{t('text')}</Label>
          <Input
            id={`${id}-text`}
            value={text}
            maxLength={300}
            aria-describedby={`${id}-text-hint`}
            onChange={(event) => setText(event.target.value)}
          />
          <FieldHint id={`${id}-text-hint`}>{t('textHint')}</FieldHint>
        </div>
      )}
      {opensPage(href) && (
        <label className="flex min-h-10 items-center gap-2 text-sm text-ink">
          <input
            type="checkbox"
            className="size-4 accent-brand-700"
            checked={effectiveNewTab}
            onChange={(event) => setNewTab(event.target.checked)}
          />
          {t('newTab')}
        </label>
      )}
      <DialogFooter className="sm:justify-between">
        <div>
          {initial.href !== '' && (
            <Button type="button" variant="danger" onClick={onRemove}>
              {t('remove')}
            </Button>
          )}
        </div>
        <div className="flex flex-col-reverse gap-2 sm:flex-row">
          <Button type="button" variant="ghost" onClick={onCancel}>
            {t('cancel')}
          </Button>
          <Button type="submit" variant="primary">
            {t('save')}
          </Button>
        </div>
      </DialogFooter>
    </form>
  );
}
