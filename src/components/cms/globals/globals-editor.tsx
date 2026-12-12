'use client';

import { zodResolver } from '@hookform/resolvers/zod';
import { ArrowDown, ArrowUp, Plus, Trash2 } from 'lucide-react';
import { useLocale, useTranslations } from 'next-intl';
import { Tabs as TabsPrimitive } from 'radix-ui';
import { useState } from 'react';
import {
  Controller,
  useFieldArray,
  useForm,
  type Control,
  type FieldValues,
  type Path,
  type Resolver,
  type UseFormRegister,
} from 'react-hook-form';
import { toast } from 'sonner';
import type { CmsGlobalKey, CmsGlobalState } from '@/application/read-models/cms';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { FieldError, FieldHint, Input, Label, Textarea } from '@/components/ui/field';
import type { Locale } from '@/domain/shared/types';
import { useRouter } from '@/i18n/navigation';
import { publishGlobalAction, saveGlobalAction } from '@/web/cms/globals-actions';
import {
  GLOBAL_SCHEMAS,
  type AnnouncementGlobal,
  type ContactGlobal,
  type FooterGlobal,
  type HeaderGlobal,
} from '@/web/cms/globals';
import { useActionMessage } from '../use-action-message';

const EMPTY = {
  header: { logo: { mediaId: null, alt: 'ChefConnectMX' }, menu: [], cta: { label: '', href: '' } },
  footer: { columns: [], legal: [], social: [], note: '' },
  announcement: {
    enabled: false,
    text: '',
    linkLabel: '',
    href: '',
    startsAt: null,
    endsAt: null,
  },
  contact: { email: '', whatsapp: '', phone: '', hours: '', address: '' },
} as const satisfies {
  header: HeaderGlobal;
  footer: FooterGlobal;
  announcement: AnnouncementGlobal;
  contact: ContactGlobal;
};

/** El borrador guardado si cumple el esquema; si no, el de partida con lo que se pueda rescatar. */
function initialValues<K extends CmsGlobalKey>(key: K, state: CmsGlobalState | null) {
  const parsed = GLOBAL_SCHEMAS[key].safeParse(state?.draft);
  if (parsed.success) return parsed.data;
  const draft = state?.draft && typeof state.draft === 'object' ? state.draft : {};
  const merged = { ...EMPTY[key], ...draft } as unknown;
  const retry = GLOBAL_SCHEMAS[key].safeParse(merged);
  return retry.success ? retry.data : EMPTY[key];
}

/**
 * Globales del sitio por idioma (encabezado, pie, aviso y contacto) con react-hook-form + zod: guardar borrador y publicar
 * por separado, como las páginas. El esquema es el mismo que usa la lectura pública (`web/cms/globals.ts`).
 */
export function GlobalsEditor({
  locale,
  states,
}: {
  locale: Locale;
  states: Readonly<Record<CmsGlobalKey, CmsGlobalState | null>>;
}) {
  const t = useTranslations('cms.globals');
  const router = useRouter();
  const panelLocale = useLocale();

  return (
    <div className="space-y-5">
      <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('locale')}>
        <span className="text-sm font-medium text-ink">{t('locale')}:</span>
        {(['es', 'en'] as const).map((value) => (
          <Button
            key={value}
            type="button"
            size="sm"
            variant={value === locale ? 'dark' : 'secondary'}
            aria-pressed={value === locale}
            onClick={() => router.push(`/admin/cms/globals?locale=${value}`)}
          >
            {value.toUpperCase()}
          </Button>
        ))}
      </div>

      <TabsPrimitive.Root defaultValue="header" className="space-y-4">
        <TabsPrimitive.List
          aria-label={t('title')}
          className="flex flex-wrap gap-1 border-b border-line"
        >
          {(['header', 'footer', 'announcement', 'contact'] as const).map((key) => (
            <TabsPrimitive.Trigger
              key={key}
              value={key}
              className="-mb-px min-h-10 border-b-2 border-transparent px-3 text-sm font-semibold text-stone data-[state=active]:border-brand-700 data-[state=active]:text-ink"
            >
              {t(`tabs.${key}`)}
            </TabsPrimitive.Trigger>
          ))}
        </TabsPrimitive.List>
        {(['header', 'footer', 'announcement', 'contact'] as const).map((key) => (
          <TabsPrimitive.Content key={key} value={key}>
            <GlobalForm
              key={`${key}-${locale}`}
              globalKey={key}
              locale={locale}
              state={states[key]}
              panelLocale={panelLocale}
            />
          </TabsPrimitive.Content>
        ))}
      </TabsPrimitive.Root>
    </div>
  );
}

function GlobalForm({
  globalKey,
  locale,
  state,
  panelLocale,
}: {
  globalKey: CmsGlobalKey;
  locale: Locale;
  state: CmsGlobalState | null;
  panelLocale: string;
}) {
  const t = useTranslations('cms.globals');
  const message = useActionMessage();
  const [status, setStatus] = useState({
    unpublished: state?.hasUnpublishedChanges ?? false,
    publishedAt: state?.publishedAt ?? null,
  });
  const form = useForm<FieldValues>({
    resolver: zodResolver(GLOBAL_SCHEMAS[globalKey] as never) as unknown as Resolver<FieldValues>,
    defaultValues: initialValues(globalKey, state) as FieldValues,
    mode: 'onBlur',
  });
  const [busy, setBusy] = useState(false);

  const save = async (values: FieldValues): Promise<boolean> => {
    const result = await saveGlobalAction(globalKey, locale, values);
    if (!result.ok) {
      toast.error(message(result));
      return false;
    }
    setStatus((current) => ({ ...current, unpublished: result.value.hasUnpublishedChanges }));
    form.reset(values);
    return true;
  };

  const onSave = form.handleSubmit(
    async (values) => {
      setBusy(true);
      if (await save(values)) toast.success(t('saved'));
      setBusy(false);
    },
    () => toast.error(t('invalid')),
  );

  const onPublish = form.handleSubmit(
    async (values) => {
      setBusy(true);
      if (await save(values)) {
        const result = await publishGlobalAction(globalKey, locale);
        if (result.ok) {
          setStatus({ unpublished: false, publishedAt: new Date().toISOString() });
          toast.success(t('published'));
        } else toast.error(message(result));
      }
      setBusy(false);
    },
    () => toast.error(t('invalid')),
  );

  const { register, control, formState } = form;
  const error = (name: string): string | undefined => {
    const parts = name.split('.');
    let node: unknown = formState.errors;
    for (const part of parts) node = (node as Record<string, unknown> | undefined)?.[part];
    return (node as { message?: string } | undefined)?.message ? t('invalid') : undefined;
  };

  return (
    <Card>
      <CardContent className="space-y-6">
        <div className="flex flex-wrap items-center gap-2 text-sm">
          {status.publishedAt ? (
            <Badge tone="success">
              {t('publishedAt', {
                date: new Intl.DateTimeFormat(panelLocale, {
                  dateStyle: 'medium',
                  timeStyle: 'short',
                }).format(new Date(status.publishedAt)),
              })}
            </Badge>
          ) : (
            <Badge tone="warning">{t('neverPublished')}</Badge>
          )}
          {status.unpublished || form.formState.isDirty ? (
            <Badge tone="warning">{t('unpublished')}</Badge>
          ) : (
            status.publishedAt && <Badge tone="neutral">{t('upToDate')}</Badge>
          )}
        </div>

        {globalKey === 'header' && (
          <>
            <LinksEditor
              control={control}
              register={register}
              name="menu"
              title={t('header.menu')}
              hint={t('header.menuHint')}
              max={10}
              withChildren
            />
            <fieldset className="space-y-3">
              <legend className="text-sm font-semibold text-ink">{t('header.cta')}</legend>
              <FieldHint className="mt-0">{t('header.ctaHint')}</FieldHint>
              <div className="grid gap-3 sm:grid-cols-2">
                <TextField
                  label={t('label')}
                  id="cta-label"
                  {...register('cta.label')}
                  error={error('cta.label')}
                />
                <TextField
                  label={t('href')}
                  id="cta-href"
                  {...register('cta.href')}
                  error={error('cta.href')}
                  hint={t('hrefHint')}
                />
              </div>
            </fieldset>
            <TextField
              label={t('header.logoAlt')}
              id="logo-alt"
              {...register('logo.alt')}
              error={error('logo.alt')}
            />
          </>
        )}

        {globalKey === 'footer' && (
          <>
            <ColumnsEditor control={control} register={register} />
            <LinksEditor
              control={control}
              register={register}
              name="legal"
              title={t('footer.legal')}
              max={6}
            />
            <LinksEditor
              control={control}
              register={register}
              name="social"
              title={t('footer.social')}
              max={8}
            />
            <div>
              <Label htmlFor="footer-note">{t('footer.note')}</Label>
              <Textarea id="footer-note" maxLength={300} {...register('note')} />
            </div>
          </>
        )}

        {globalKey === 'announcement' && (
          <>
            <label className="flex min-h-10 items-center gap-2 text-sm font-medium text-ink">
              <input type="checkbox" className="size-4 accent-brand-700" {...register('enabled')} />
              {t('announcement.enabled')}
            </label>
            <TextField
              label={t('announcement.text')}
              id="ann-text"
              maxLength={160}
              {...register('text')}
              error={error('text')}
            />
            <div className="grid gap-3 sm:grid-cols-2">
              <TextField
                label={t('announcement.linkLabel')}
                id="ann-link"
                maxLength={60}
                {...register('linkLabel')}
                error={error('linkLabel')}
              />
              <TextField
                label={t('announcement.href')}
                id="ann-href"
                {...register('href')}
                error={error('href')}
                hint={t('hrefHint')}
              />
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              {(['startsAt', 'endsAt'] as const).map((name) => (
                <Controller
                  key={name}
                  control={control}
                  name={name}
                  render={({ field }) => (
                    <div>
                      <Label htmlFor={`ann-${name}`}>{t(`announcement.${name}`)}</Label>
                      <Input
                        id={`ann-${name}`}
                        type="datetime-local"
                        value={field.value ? toLocalInput(field.value as string) : ''}
                        onChange={(event) =>
                          field.onChange(
                            event.target.value ? new Date(event.target.value).toISOString() : null,
                          )
                        }
                      />
                    </div>
                  )}
                />
              ))}
            </div>
          </>
        )}

        {globalKey === 'contact' && (
          <div className="grid gap-4 sm:grid-cols-2">
            <TextField
              label={t('contact.email')}
              id="c-email"
              type="email"
              {...register('email')}
              error={error('email')}
            />
            <TextField
              label={t('contact.whatsapp')}
              id="c-wa"
              inputMode="numeric"
              {...register('whatsapp')}
              error={error('whatsapp')}
            />
            <TextField
              label={t('contact.phone')}
              id="c-phone"
              {...register('phone')}
              error={error('phone')}
            />
            <TextField
              label={t('contact.hours')}
              id="c-hours"
              {...register('hours')}
              error={error('hours')}
            />
            <div className="sm:col-span-2">
              <TextField
                label={t('contact.address')}
                id="c-address"
                {...register('address')}
                error={error('address')}
              />
            </div>
          </div>
        )}

        <div className="flex flex-wrap gap-2 border-t border-line pt-4">
          <Button type="button" variant="secondary" disabled={busy} onClick={() => void onSave()}>
            {t('saveDraft')}
          </Button>
          <Button type="button" variant="primary" disabled={busy} onClick={() => void onPublish()}>
            {t('publish')}
          </Button>
        </div>
      </CardContent>
    </Card>
  );
}

/** ISO‑8601 → valor de `datetime-local` en la hora de la computadora. */
function toLocalInput(iso: string): string {
  const date = new Date(iso);
  if (Number.isNaN(date.getTime())) return '';
  const pad = (n: number) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function TextField({
  label,
  id,
  error,
  hint,
  ...props
}: React.ComponentProps<'input'> & {
  label: string;
  id: string;
  error?: string | undefined;
  hint?: string;
}) {
  return (
    <div>
      <Label htmlFor={id}>{label}</Label>
      <Input id={id} aria-invalid={error ? true : undefined} {...props} />
      {error ? <FieldError>{error}</FieldError> : hint ? <FieldHint>{hint}</FieldHint> : null}
    </div>
  );
}

function LinksEditor({
  control,
  register,
  name,
  title,
  hint,
  max,
  withChildren = false,
}: {
  control: Control<FieldValues>;
  register: UseFormRegister<FieldValues>;
  name: string;
  title: string;
  hint?: string;
  max: number;
  withChildren?: boolean;
}) {
  const t = useTranslations('cms.globals');
  const { fields, append, remove, move } = useFieldArray({ control, name });
  return (
    <fieldset className="space-y-3">
      <legend className="text-sm font-semibold text-ink">{title}</legend>
      {hint && <FieldHint className="mt-0">{hint}</FieldHint>}
      <ol className="space-y-2">
        {fields.map((field, index) => (
          <li key={field.id} className="rounded-xl border border-line p-3">
            <div className="grid gap-2 sm:grid-cols-[1fr_1fr_auto]">
              <Input
                aria-label={`${title} ${index + 1}: ${t('label')}`}
                placeholder={t('label')}
                maxLength={80}
                {...register(`${name}.${index}.label` as Path<FieldValues>)}
              />
              <Input
                aria-label={`${title} ${index + 1}: ${t('href')}`}
                placeholder="/how-it-works"
                {...register(`${name}.${index}.href` as Path<FieldValues>)}
              />
              <span className="flex gap-1">
                <Button
                  type="button"
                  size="icon-sm"
                  variant="ghost"
                  aria-label={t('moveUp')}
                  disabled={index === 0}
                  onClick={() => move(index, index - 1)}
                >
                  <ArrowUp />
                </Button>
                <Button
                  type="button"
                  size="icon-sm"
                  variant="ghost"
                  aria-label={t('moveDown')}
                  disabled={index === fields.length - 1}
                  onClick={() => move(index, index + 1)}
                >
                  <ArrowDown />
                </Button>
                <Button
                  type="button"
                  size="icon-sm"
                  variant="ghost"
                  aria-label={t('remove')}
                  onClick={() => remove(index)}
                >
                  <Trash2 />
                </Button>
              </span>
            </div>
            {withChildren && (
              <div className="mt-3 border-l-2 border-line pl-3">
                <LinksEditor
                  control={control}
                  register={register}
                  name={`${name}.${index}.children`}
                  title={t('header.children')}
                  max={8}
                />
              </div>
            )}
          </li>
        ))}
      </ol>
      {fields.length < max && (
        <Button
          type="button"
          size="sm"
          variant="secondary"
          onClick={() =>
            append(withChildren ? { label: '', href: '', children: [] } : { label: '', href: '' })
          }
        >
          <Plus />
          {t('add')}
        </Button>
      )}
    </fieldset>
  );
}

function ColumnsEditor({
  control,
  register,
}: {
  control: Control<FieldValues>;
  register: UseFormRegister<FieldValues>;
}) {
  const t = useTranslations('cms.globals');
  const { fields, append, remove } = useFieldArray({ control, name: 'columns' });
  return (
    <fieldset className="space-y-3">
      <legend className="text-sm font-semibold text-ink">{t('footer.columns')}</legend>
      {fields.map((field, index) => (
        <div key={field.id} className="space-y-3 rounded-xl border border-line p-3">
          <div className="flex items-end gap-2">
            <div className="flex-1">
              <Label
                htmlFor={`col-${index}`}
              >{`${t('footer.column')} ${index + 1}: ${t('footer.columnTitle')}`}</Label>
              <Input
                id={`col-${index}`}
                maxLength={80}
                {...register(`columns.${index}.title` as Path<FieldValues>)}
              />
            </div>
            <Button
              type="button"
              size="icon-sm"
              variant="ghost"
              aria-label={t('remove')}
              onClick={() => remove(index)}
            >
              <Trash2 />
            </Button>
          </div>
          <LinksEditor
            control={control}
            register={register}
            name={`columns.${index}.links`}
            title={t('footer.links')}
            max={10}
          />
        </div>
      ))}
      {fields.length < 2 && (
        <Button
          type="button"
          size="sm"
          variant="secondary"
          onClick={() => append({ title: '', links: [] })}
        >
          <Plus />
          {t('add')}
        </Button>
      )}
    </fieldset>
  );
}
