'use client';

import { Loader2 } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useActionState, useId, useState, type ReactNode } from 'react';
import { keepFieldsOnSubmit } from '@/components/keep-fields-on-submit';
import { toast } from 'sonner';
import { Button, type ButtonProps } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTrigger,
} from '@/components/ui/dialog';
import { FieldError, FieldHint, Input, Label, NativeSelect, Textarea } from '@/components/ui/field';
import {
  GONE_STATUS_CODES,
  REDIRECT_MATCH_TYPES,
  REDIRECT_STATUS_CODES,
  type RedirectMatchType,
} from '@/domain/seo/redirects';
import type { RedirectFormState } from '@/web/seo/actions';
import { useErrorMessage } from '../editor/parts';

export interface RedirectDraft {
  readonly id?: string;
  readonly source: string;
  readonly target: string;
  readonly statusCode: number;
  readonly matchType: RedirectMatchType;
  readonly preserveQuery: boolean;
  readonly isActive: boolean;
  readonly note: string;
}

const EMPTY: RedirectDraft = {
  source: '',
  target: '',
  statusCode: 301,
  matchType: 'exact',
  preserveQuery: true,
  isActive: true,
  note: '',
};

/**
 * Diálogo para crear o editar una redirección. Muestra en el campo los errores de la API (bucle, origen duplicado,
 * expresión inválida, destino no válido) y se cierra al guardar. `action` es `saveRedirectAction` o, desde el monitor
 * de 404, `redirectNotFoundAction` (que solo usa destino y código).
 */
export function RedirectDialog({
  action,
  initial,
  title,
  description,
  triggerLabel,
  triggerIcon,
  triggerVariant = 'secondary',
  triggerSize = 'sm',
  sourceLocked = false,
  extraFields,
}: {
  action: (state: RedirectFormState, formData: FormData) => Promise<RedirectFormState>;
  initial?: Partial<RedirectDraft>;
  title: string;
  description?: string;
  triggerLabel: string;
  triggerIcon?: ReactNode;
  triggerVariant?: ButtonProps['variant'];
  triggerSize?: ButtonProps['size'];
  /** El origen no se edita (crear desde un 404). */
  sourceLocked?: boolean;
  /** Campos ocultos extra (id del 404). */
  extraFields?: Readonly<Record<string, string>>;
}) {
  const t = useTranslations('seo.admin.redirects');
  const dialog = useTranslations('panel.dialog');
  const errorMessage = useErrorMessage();
  const id = useId();
  const draft = { ...EMPTY, ...initial };
  const [open, setOpen] = useState(false);
  const [statusCode, setStatusCode] = useState(draft.statusCode);
  const [matchType, setMatchType] = useState<RedirectMatchType>(draft.matchType);
  const [state, formAction, pending] = useActionState(
    async (previous: RedirectFormState, formData: FormData): Promise<RedirectFormState> => {
      const next = await action(previous, formData);
      if (next.status === 'saved') {
        toast.success(t('saved'));
        setOpen(false);
      }
      return next;
    },
    { status: 'idle' },
  );

  const gone = GONE_STATUS_CODES.includes(statusCode);
  const error =
    state.status === 'error' ? errorMessage(state.code ?? 'validation_failed', state.reason) : null;
  const errorOn = (name: string) =>
    state.status === 'error' && state.field === name ? error : null;
  const generalError =
    state.status === 'error' && !['source', 'target'].includes(state.field ?? '') ? error : null;

  return (
    <Dialog open={open} onOpenChange={setOpen}>
      <DialogTrigger asChild>
        <Button type="button" variant={triggerVariant} size={triggerSize}>
          {triggerIcon}
          {triggerLabel}
        </Button>
      </DialogTrigger>
      <DialogContent closeLabel={dialog('close')} className="max-w-xl">
        <DialogHeader title={title} description={description} />
        <form
          action={formAction}
          onSubmit={keepFieldsOnSubmit(formAction)}
          className="space-y-4"
          noValidate
        >
          {draft.id && <input type="hidden" name="id" value={draft.id} />}
          {Object.entries(extraFields ?? {}).map(([name, value]) => (
            <input key={name} type="hidden" name={name} value={value} />
          ))}

          {!sourceLocked && (
            <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_10rem]">
              <div>
                <Label htmlFor={`${id}-source`}>{t('fields.source')}</Label>
                <Input
                  id={`${id}-source`}
                  name="source"
                  required
                  maxLength={255}
                  defaultValue={draft.source}
                  placeholder={matchType === 'regex' ? '^/our-chefs/(.+)$' : '/es/nosotros-viejo'}
                  aria-invalid={Boolean(errorOn('source'))}
                  className="font-mono text-xs"
                />
                {errorOn('source') ? (
                  <FieldError>{errorOn('source')}</FieldError>
                ) : (
                  <FieldHint>{t(`hints.source.${matchType}`)}</FieldHint>
                )}
              </div>
              <div>
                <Label htmlFor={`${id}-type`}>{t('fields.matchType')}</Label>
                <NativeSelect
                  id={`${id}-type`}
                  name="matchType"
                  value={matchType}
                  onChange={(event) => setMatchType(event.target.value as RedirectMatchType)}
                >
                  {REDIRECT_MATCH_TYPES.map((type) => (
                    <option key={type} value={type}>
                      {t(`matchTypes.${type}`)}
                    </option>
                  ))}
                </NativeSelect>
              </div>
            </div>
          )}
          {sourceLocked && (
            <p className="rounded-lg bg-cream px-3 py-2 font-mono text-xs text-ink">
              {draft.source}
            </p>
          )}

          <div className="grid gap-4 sm:grid-cols-[minmax(0,1fr)_10rem]">
            <div>
              <Label htmlFor={`${id}-target`}>{t('fields.target')}</Label>
              <Input
                id={`${id}-target`}
                name="target"
                maxLength={500}
                defaultValue={draft.target}
                disabled={gone}
                placeholder={gone ? t('noTarget') : '/es/how-it-works'}
                aria-invalid={Boolean(errorOn('target'))}
                className="font-mono text-xs"
              />
              {errorOn('target') ? (
                <FieldError>{errorOn('target')}</FieldError>
              ) : (
                <FieldHint>
                  {gone
                    ? t('hints.gone')
                    : t(matchType === 'regex' ? 'hints.targetRegex' : 'hints.target')}
                </FieldHint>
              )}
            </div>
            <div>
              <Label htmlFor={`${id}-code`}>{t('fields.statusCode')}</Label>
              <NativeSelect
                id={`${id}-code`}
                name="statusCode"
                value={String(statusCode)}
                onChange={(event) => setStatusCode(Number(event.target.value))}
              >
                {REDIRECT_STATUS_CODES.map((code) => (
                  <option key={code} value={code}>
                    {t(`codes.${code}`)}
                  </option>
                ))}
              </NativeSelect>
            </div>
          </div>

          {!sourceLocked && (
            <>
              <div className="flex flex-wrap gap-x-6 gap-y-3">
                <label className="flex items-center gap-2 text-sm text-ink">
                  <input
                    type="checkbox"
                    name="preserveQuery"
                    defaultChecked={draft.preserveQuery}
                    className="size-4 accent-brand-700"
                  />
                  {t('fields.preserveQuery')}
                </label>
                <label className="flex items-center gap-2 text-sm text-ink">
                  <input
                    type="checkbox"
                    name="isActive"
                    defaultChecked={draft.isActive}
                    className="size-4 accent-brand-700"
                  />
                  {t('fields.isActive')}
                </label>
              </div>
              <div>
                <Label htmlFor={`${id}-note`}>{t('fields.note')}</Label>
                <Textarea
                  id={`${id}-note`}
                  name="note"
                  rows={2}
                  maxLength={500}
                  defaultValue={draft.note}
                />
              </div>
            </>
          )}

          {generalError && (
            <p
              role="alert"
              className="rounded-lg border border-danger/25 bg-danger/5 px-3 py-2 text-sm text-danger"
            >
              {generalError}
            </p>
          )}

          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
              {dialog('cancel')}
            </Button>
            <Button type="submit" variant="primary" disabled={pending}>
              {pending && <Loader2 className="animate-spin" aria-hidden="true" />}
              {t('save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
