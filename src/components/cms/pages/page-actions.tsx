'use client';

import { Plus, Wand2 } from 'lucide-react';
import { useLocale, useTranslations } from 'next-intl';
import { useState } from 'react';
import { toast } from 'sonner';
import { CMS_TEMPLATES, type CmsTemplate } from '@/application/read-models/cms';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader } from '@/components/ui/dialog';
import { FieldError, FieldHint, Input, Label, NativeSelect } from '@/components/ui/field';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { useRouter } from '@/i18n/navigation';
import { createFromStarterAction, createPageAction, translatePageAction } from '@/web/cms/actions';
import { checkPagePath } from '@/web/cms/paths';
import { useActionMessage } from '../use-action-message';

/** `Sobre nosotros` → `/sobre-nosotros` (sugerencia de ruta a partir del título). */
export function slugify(title: string): string {
  const slug = title
    .normalize('NFD')
    .replace(/[̀-ͯ]/g, '')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '-')
    .replace(/^-+|-+$/g, '')
    .slice(0, 80);
  return slug ? `/${slug}` : '';
}

/** «Nueva página»: título, ruta (sugerida del título), idioma y plantilla. Crea el borrador y abre el editor. */
export function CreatePageButton() {
  const t = useTranslations('cms.pages');
  const c = useTranslations('cms.pages.create');
  const reasons = useTranslations('cms.reasons');
  const panelLocale = useLocale() as Locale;
  const router = useRouter();
  const message = useActionMessage();
  const [open, setOpen] = useState(false);
  const [title, setTitle] = useState('');
  const [path, setPath] = useState('');
  const [touched, setTouched] = useState(false);
  const [locale, setLocale] = useState<Locale>(panelLocale);
  const [template, setTemplate] = useState<CmsTemplate>('default');
  const [busy, setBusy] = useState(false);

  const check = path ? checkPagePath(path) : null;
  const pathError =
    check && !check.ok ? reasons(check.reason, { segment: check.segment ?? '' }) : null;

  const submit = async () => {
    setBusy(true);
    const result = await createPageAction({ title, path, locale, template });
    setBusy(false);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    setOpen(false);
    router.push(`/admin/cms/${result.value.pageId}`);
  };

  return (
    <>
      <Button type="button" variant="primary" onClick={() => setOpen(true)}>
        <Plus />
        {t('new')}
      </Button>
      <Dialog open={open} onOpenChange={setOpen}>
        <DialogContent closeLabel={c('cancel')}>
          <DialogHeader title={c('title')} description={c('description')} />
          <form
            className="space-y-4"
            onSubmit={(event) => {
              event.preventDefault();
              void submit();
            }}
          >
            <div>
              <Label htmlFor="new-title">{c('titleLabel')}</Label>
              <Input
                id="new-title"
                required
                maxLength={200}
                value={title}
                onChange={(event) => {
                  setTitle(event.target.value);
                  if (!touched) setPath(slugify(event.target.value));
                }}
              />
            </div>
            <div>
              <Label htmlFor="new-path">{c('pathLabel')}</Label>
              <Input
                id="new-path"
                required
                maxLength={190}
                value={path}
                aria-invalid={pathError ? true : undefined}
                aria-describedby="new-path-hint"
                onChange={(event) => {
                  setTouched(true);
                  setPath(event.target.value);
                }}
              />
              {pathError ? (
                <FieldError id="new-path-hint">{pathError}</FieldError>
              ) : (
                <FieldHint id="new-path-hint">{c('pathHint')}</FieldHint>
              )}
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <Label htmlFor="new-locale">{c('locale')}</Label>
                <NativeSelect
                  id="new-locale"
                  value={locale}
                  onChange={(event) => setLocale(event.target.value as Locale)}
                >
                  {LOCALES.map((value) => (
                    <option key={value} value={value}>
                      {t(`locale.${value}`)}
                    </option>
                  ))}
                </NativeSelect>
              </div>
              <div>
                <Label htmlFor="new-template">{c('template')}</Label>
                <NativeSelect
                  id="new-template"
                  value={template}
                  onChange={(event) => setTemplate(event.target.value as CmsTemplate)}
                >
                  {CMS_TEMPLATES.filter((value) => value !== 'home').map((value) => (
                    <option key={value} value={value}>
                      {t(`template.${value}`)}
                    </option>
                  ))}
                </NativeSelect>
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
                {c('cancel')}
              </Button>
              <Button
                type="submit"
                variant="primary"
                disabled={busy || title.trim() === '' || !check?.ok}
              >
                {busy ? c('creating') : c('submit')}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </>
  );
}

/** «Traducir a EN» desde el listado: crea la traducción (borrador) y abre su editor. */
export function TranslateButton({ pageId, target }: { pageId: string; target: Locale }) {
  const t = useTranslations('cms.pages');
  const router = useRouter();
  const message = useActionMessage();
  const [busy, setBusy] = useState(false);
  return (
    <Button
      type="button"
      size="sm"
      variant="ghost"
      disabled={busy}
      onClick={async () => {
        setBusy(true);
        const result = await translatePageAction(pageId, target);
        setBusy(false);
        if (!result.ok) {
          toast.error(message(result));
          return;
        }
        toast.success(t('translated'));
        router.push(`/admin/cms/${result.value.pageId}`);
      }}
    >
      {t('translate', { locale: target.toUpperCase() })}
    </Button>
  );
}

/** «Crear desde el diseño actual»: borrador con el contenido de la página en código y abre su editor. */
export function StarterButton({ starter, locale }: { starter: string; locale: Locale }) {
  const t = useTranslations('cms.pages.code');
  const router = useRouter();
  const message = useActionMessage();
  const [busy, setBusy] = useState(false);
  return (
    <Button
      type="button"
      size="sm"
      variant="secondary"
      disabled={busy}
      onClick={async () => {
        setBusy(true);
        const result = await createFromStarterAction(locale, starter);
        setBusy(false);
        if (!result.ok) {
          toast.error(message(result));
          return;
        }
        toast.success(t('created'));
        router.push(`/admin/cms/${result.value.pageId}`);
      }}
    >
      <Wand2 />
      {busy ? t('creating') : t('create')}
    </Button>
  );
}
