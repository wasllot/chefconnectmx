'use client';

import { zodResolver } from '@hookform/resolvers/zod';
import { Loader2, X } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useId, useState, useTransition } from 'react';
import { useForm, useWatch } from 'react-hook-form';
import { z } from 'zod';
import { REJECTION_REASONS, type RejectionReason } from '@/application/read-models/panels';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTrigger,
} from '@/components/ui/dialog';
import { FieldError, FieldHint, Input, Label, NativeSelect, Textarea } from '@/components/ui/field';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';

/** Plantilla tal como llega del servidor (objeto plano). */
export interface RejectTemplate {
  readonly id: string;
  readonly name: string;
  readonly reasonCode: RejectionReason | null;
  readonly body: { readonly es: string; readonly en: string };
}

/**
 * Rechazo de una solicitud con motivo obligatorio (docs/research/01 §4.2, A-02): se elige un motivo de la lista y se
 * puede añadir un mensaje (obligatorio en «otro»), que también llega al comensal en el aviso de rechazo. Con plantillas
 * guardadas, elegir una rellena el motivo y el mensaje en el idioma del comensal (si está vacío, en el otro) y se puede
 * editar; «Guardar como plantilla» guarda el mensaje para la próxima vez. Validación con react-hook-form + zod; la Server
 * Action valida otra vez y guarda `"<código>: <texto>"`.
 */
export function RejectRequestForm({
  summary,
  action,
  templates = [],
  dinerLocale = 'es',
}: {
  /** Resumen de la solicitud para el título (paquete · fecha). */
  summary: string;
  action: (formData: FormData) => Promise<void>;
  templates?: readonly RejectTemplate[];
  dinerLocale?: Locale;
}) {
  const t = useTranslations('panel.rejection');
  const dialog = useTranslations('panel.dialog');
  const [open, setOpen] = useState(false);
  const [pending, startTransition] = useTransition();
  const id = useId();

  const schema = z
    .object({
      code: z.enum(REJECTION_REASONS, { message: t('chooseReason') }),
      note: z.string().trim().max(500, t('tooLong')),
      saveTemplate: z.boolean(),
      templateName: z.string().trim().max(80, t('tooLong')),
    })
    .refine((value) => value.code !== 'other' || value.note.length >= 3, {
      path: ['note'],
      message: t('noteRequired'),
    })
    .refine((value) => !value.saveTemplate || value.templateName.length > 0, {
      path: ['templateName'],
      message: t('templateNameRequired'),
    });
  type Values = z.input<typeof schema>;

  const form = useForm<Values>({
    resolver: zodResolver(schema),
    defaultValues: {
      code: undefined as unknown as Values['code'],
      note: '',
      saveTemplate: false,
      templateName: '',
    },
  });
  const code = useWatch({ control: form.control, name: 'code' });
  const saveTemplate = useWatch({ control: form.control, name: 'saveTemplate' });

  const applyTemplate = (templateId: string) => {
    const template = templates.find((candidate) => candidate.id === templateId);
    if (!template) return;
    const other: Locale = dinerLocale === 'es' ? 'en' : 'es';
    const text = template.body[dinerLocale].trim() || template.body[other].trim();
    if (template.reasonCode) form.setValue('code', template.reasonCode, { shouldValidate: true });
    form.setValue('note', text, { shouldValidate: true });
  };

  const onSubmit = form.handleSubmit((values) => {
    const data = new FormData();
    data.set('code', values.code);
    data.set('note', values.note);
    data.set('dinerLocale', dinerLocale);
    if (values.saveTemplate) {
      data.set('saveTemplate', 'on');
      data.set('templateName', values.templateName);
    }
    startTransition(() => action(data));
  });

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) form.reset();
      }}
    >
      <DialogTrigger asChild>
        <Button type="button" variant="secondary">
          <X aria-hidden="true" />
          {t('trigger')}
        </Button>
      </DialogTrigger>
      <DialogContent closeLabel={dialog('close')}>
        <DialogHeader title={t('title')} description={t('description', { summary })} />
        <form onSubmit={onSubmit} className="space-y-4" noValidate>
          {templates.length > 0 && (
            <div>
              <Label htmlFor={`${id}-template`}>{t('template')}</Label>
              <NativeSelect
                id={`${id}-template`}
                defaultValue=""
                onChange={(event) => applyTemplate(event.target.value)}
                aria-describedby={`${id}-template-hint`}
              >
                <option value="">{t('noTemplate')}</option>
                {templates.map((template) => (
                  <option key={template.id} value={template.id}>
                    {template.name}
                  </option>
                ))}
              </NativeSelect>
              <FieldHint id={`${id}-template-hint`}>
                {t('templateHint', { language: t(`languages.${dinerLocale}`) })}{' '}
                <Link
                  href="/ally/requests/templates"
                  className="font-semibold text-brand-700 hover:underline"
                >
                  {t('manageTemplates')}
                </Link>
              </FieldHint>
            </div>
          )}
          <fieldset aria-describedby={form.formState.errors.code ? `${id}-code-error` : undefined}>
            <legend className="mb-2 text-sm font-medium text-ink">{t('reason')}</legend>
            <div className="grid gap-2 sm:grid-cols-2">
              {REJECTION_REASONS.map((reason) => (
                <label
                  key={reason}
                  className={cn(
                    'flex min-h-11 cursor-pointer items-center gap-2.5 rounded-xl border px-3 py-2 text-sm transition-colors',
                    code === reason
                      ? 'border-brand-700 bg-brand-50 text-ink'
                      : 'border-line text-ink hover:border-brand-300',
                  )}
                >
                  <input
                    type="radio"
                    value={reason}
                    {...form.register('code')}
                    className="size-4 accent-brand-700"
                  />
                  {t(`reasons.${reason}`)}
                </label>
              ))}
            </div>
            {form.formState.errors.code && (
              <FieldError id={`${id}-code-error`}>{form.formState.errors.code.message}</FieldError>
            )}
          </fieldset>
          <div>
            <Label htmlFor={`${id}-note`}>
              {code === 'other' ? t('noteRequiredLabel') : t('noteLabel')}
            </Label>
            <Textarea
              id={`${id}-note`}
              rows={3}
              maxLength={500}
              aria-invalid={form.formState.errors.note ? true : undefined}
              {...form.register('note')}
            />
            {form.formState.errors.note ? (
              <FieldError>{form.formState.errors.note.message}</FieldError>
            ) : (
              <FieldHint>{t('noteHint')}</FieldHint>
            )}
          </div>
          <div className="space-y-2">
            <label className="flex cursor-pointer items-center gap-2 text-sm text-ink">
              <input
                type="checkbox"
                {...form.register('saveTemplate')}
                className="size-4 accent-brand-700"
              />
              {t('saveAsTemplate')}
            </label>
            {saveTemplate && (
              <div>
                <Label htmlFor={`${id}-template-name`}>{t('templateName')}</Label>
                <Input
                  id={`${id}-template-name`}
                  maxLength={80}
                  aria-invalid={form.formState.errors.templateName ? true : undefined}
                  {...form.register('templateName')}
                />
                {form.formState.errors.templateName && (
                  <FieldError>{form.formState.errors.templateName.message}</FieldError>
                )}
              </div>
            )}
          </div>
          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
              {dialog('cancel')}
            </Button>
            <Button type="submit" variant="danger" disabled={pending}>
              {pending && <Loader2 className="animate-spin" aria-hidden="true" />}
              {t('submit')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}
