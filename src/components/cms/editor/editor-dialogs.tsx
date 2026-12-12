'use client';

import { AlertTriangle, X } from 'lucide-react';
import { useLocale, useTranslations } from 'next-intl';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import {
  CMS_TEMPLATES,
  type CmsPageRow,
  type CmsPuckData,
  type CmsTemplate,
  type CmsTranslation,
  type CmsVersionSummary,
} from '@/application/read-models/cms';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogFooter, DialogHeader } from '@/components/ui/dialog';
import { FieldHint, Input, Label, NativeSelect } from '@/components/ui/field';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { Link, useRouter } from '@/i18n/navigation';
import {
  archivePageAction,
  getVersionAction,
  listVersionsAction,
  publishAction,
  restoreVersionAction,
  translatePageAction,
  unpublishAction,
  updatePageAction,
} from '@/web/cms/actions';
import { blockLabel } from '@/web/cms/catalog';
import { puckDataOf, type ContentIssue } from '@/web/cms/content';
import { publicPath } from '@/web/cms/paths';
import { useActionMessage } from '../use-action-message';
import { Sheet } from './sheet';

export interface Conflict {
  readonly base: number;
  readonly current: number;
}

/** `datetime-local` (hora de la computadora) → ISO‑8601 UTC. */
const toIso = (local: string): string | null => (local ? new Date(local).toISOString() : null);

// ---- Publicar -------------------------------------------------------------------------------------------------------

export function PublishDialog({
  open,
  onOpenChange,
  page,
  flush,
  onChanged,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  page: CmsPageRow;
  flush: () => Promise<boolean>;
  onChanged: (page: Partial<CmsPageRow>) => void;
}) {
  const t = useTranslations('cms.editor');
  const d = useTranslations('cms.editor.publishDialog');
  const message = useActionMessage();
  const router = useRouter();
  const [mode, setMode] = useState<'now' | 'schedule'>('now');
  const [publishAt, setPublishAt] = useState('');
  const [unpublishAt, setUnpublishAt] = useState('');
  const [busy, setBusy] = useState(false);

  const publish = async () => {
    setBusy(true);
    if (!(await flush())) {
      setBusy(false);
      return;
    }
    const result = await publishAction(page.id, {
      publishAt: mode === 'schedule' ? toIso(publishAt) : null,
      unpublishAt: toIso(unpublishAt),
    });
    setBusy(false);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    onChanged({
      status: result.value.status,
      publishedAt: result.value.publishedAt,
      publishAt: result.value.publishAt,
      unpublishAt: result.value.unpublishAt,
      hasUnpublishedChanges: result.value.status === 'scheduled',
    });
    toast.success(result.value.status === 'scheduled' ? d('scheduled') : d('published'));
    onOpenChange(false);
  };

  const simple = async (kind: 'unpublish' | 'archive') => {
    if (!window.confirm(kind === 'unpublish' ? t('unpublishConfirm') : t('archiveConfirm'))) return;
    setBusy(true);
    const result =
      kind === 'unpublish' ? await unpublishAction(page.id) : await archivePageAction(page.id);
    setBusy(false);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    if (kind === 'archive') {
      toast.success(t('archived'));
      router.push('/admin/cms');
      return;
    }
    onChanged({ status: 'draft', publishAt: null, hasUnpublishedChanges: true });
    toast.success(t('unpublishedOk'));
    onOpenChange(false);
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent closeLabel={t('close')}>
        <DialogHeader title={d('title')} description={d('description')} />
        <fieldset className="space-y-2">
          <legend className="sr-only">{d('title')}</legend>
          {(['now', 'schedule'] as const).map((value) => (
            <label key={value} className="flex min-h-10 items-center gap-2 text-sm text-ink">
              <input
                type="radio"
                name="publish-mode"
                value={value}
                checked={mode === value}
                onChange={() => setMode(value)}
                className="size-4 accent-brand-700"
              />
              {value === 'now' ? d('now') : d('schedule')}
            </label>
          ))}
        </fieldset>
        {mode === 'schedule' && (
          <div>
            <Label htmlFor="publish-at">{d('publishAt')}</Label>
            <Input
              id="publish-at"
              type="datetime-local"
              value={publishAt}
              onChange={(event) => setPublishAt(event.target.value)}
            />
            <FieldHint>{d('timezone')}</FieldHint>
          </div>
        )}
        <div>
          <Label htmlFor="unpublish-at">{d('unpublishAt')}</Label>
          <Input
            id="unpublish-at"
            type="datetime-local"
            value={unpublishAt}
            onChange={(event) => setUnpublishAt(event.target.value)}
          />
        </div>
        <DialogFooter className="sm:justify-between">
          <div className="flex flex-wrap gap-2">
            {page.status !== 'draft' && (
              <Button
                type="button"
                variant="secondary"
                disabled={busy}
                onClick={() => void simple('unpublish')}
              >
                {t('unpublish')}
              </Button>
            )}
            {!page.isSystem && (
              <Button
                type="button"
                variant="danger"
                disabled={busy}
                onClick={() => void simple('archive')}
              >
                {t('archive')}
              </Button>
            )}
          </div>
          <Button
            type="button"
            variant="primary"
            disabled={busy || (mode === 'schedule' && !publishAt)}
            onClick={() => void publish()}
          >
            {mode === 'schedule' ? d('submitSchedule') : d('submit')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

// ---- Versiones ------------------------------------------------------------------------------------------------------

export function VersionsSheet({
  open,
  onOpenChange,
  pageId,
  currentVersion,
  onRestored,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  pageId: string;
  currentVersion: number;
  onRestored: () => Promise<void>;
}) {
  const t = useTranslations('cms.editor');
  const v = useTranslations('cms.editor.versionsPanel');
  const locale = useLocale();
  const message = useActionMessage();
  const [versions, setVersions] = useState<readonly CmsVersionSummary[] | null>(null);
  const [busy, setBusy] = useState<number | null>(null);

  useEffect(() => {
    if (!open) return;
    let alive = true;
    void listVersionsAction(pageId).then((result) => {
      if (!alive) return;
      if (result.ok) setVersions(result.value);
      else toast.error(message(result));
    });
    return () => {
      alive = false;
    };
  }, [open, pageId, message]);

  const restore = async (number: number) => {
    setBusy(number);
    const result = await restoreVersionAction(pageId, number);
    setBusy(null);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    await onRestored();
    toast.success(v('restored', { number }));
    onOpenChange(false);
  };

  const date = new Intl.DateTimeFormat(locale, { dateStyle: 'medium', timeStyle: 'short' });
  return (
    <Sheet
      open={open}
      onOpenChange={onOpenChange}
      title={v('title')}
      description={v('description')}
      closeLabel={t('close')}
    >
      {versions === null ? (
        <p className="text-sm text-stone">{v('loading')}</p>
      ) : versions.length === 0 ? (
        <p className="text-sm text-stone">{v('empty')}</p>
      ) : (
        <ol className="space-y-2">
          {versions.map((version) => (
            <li
              key={version.id}
              className="flex items-start justify-between gap-3 rounded-xl border border-line px-3 py-2.5"
            >
              <div className="min-w-0">
                <p className="flex flex-wrap items-center gap-2 text-sm font-semibold text-ink">
                  {v('version', { number: version.versionNo })}
                  <Badge
                    tone={
                      version.kind === 'published'
                        ? 'success'
                        : version.kind === 'draft'
                          ? 'gold'
                          : 'neutral'
                    }
                  >
                    {v(`kind.${version.kind}`)}
                  </Badge>
                  {version.versionNo === currentVersion && (
                    <Badge tone="dark">{v('current')}</Badge>
                  )}
                </p>
                <p className="mt-0.5 text-xs text-stone">
                  {date.format(new Date(version.createdAt))} ·{' '}
                  {v('words', { count: version.wordCount })}
                </p>
                {version.note && <p className="mt-1 text-xs text-stone">{version.note}</p>}
              </div>
              {version.versionNo !== currentVersion && (
                <Button
                  type="button"
                  size="sm"
                  variant="secondary"
                  disabled={busy !== null}
                  onClick={() => void restore(version.versionNo)}
                >
                  {v('restore')}
                </Button>
              )}
            </li>
          ))}
        </ol>
      )}
    </Sheet>
  );
}

// ---- Ajustes --------------------------------------------------------------------------------------------------------

export function SettingsDialog({
  open,
  onOpenChange,
  page,
  onSaved,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  page: CmsPageRow;
  onSaved: (page: Partial<CmsPageRow>) => void;
}) {
  const t = useTranslations('cms.editor');
  const s = useTranslations('cms.editor.settingsPanel');
  const templates = useTranslations('cms.pages.template');
  const message = useActionMessage();
  const [title, setTitle] = useState(page.title);
  const [path, setPath] = useState(page.path);
  const [template, setTemplate] = useState<CmsTemplate>(page.template);
  const [busy, setBusy] = useState(false);

  const submit = async () => {
    setBusy(true);
    const result = await updatePageAction(page.id, {
      title,
      template,
      ...(path !== page.path ? { path } : {}),
    });
    setBusy(false);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    const nextPath = result.value.path ?? page.path;
    onSaved({
      title: title.trim(),
      template,
      path: nextPath,
      publicPath: publicPath(page.locale, nextPath),
    });
    toast.success(result.value.redirectCreated ? s('redirectCreated') : s('saved'));
    onOpenChange(false);
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent closeLabel={t('close')}>
        <DialogHeader title={s('title')} />
        <form
          className="space-y-4"
          onSubmit={(event) => {
            event.preventDefault();
            void submit();
          }}
        >
          <div>
            <Label htmlFor="page-title">{s('titleLabel')}</Label>
            <Input
              id="page-title"
              value={title}
              maxLength={200}
              required
              onChange={(e) => setTitle(e.target.value)}
            />
          </div>
          <div>
            <Label htmlFor="page-path">{s('path')}</Label>
            <Input
              id="page-path"
              value={path}
              maxLength={190}
              disabled={page.isSystem}
              onChange={(e) => setPath(e.target.value)}
            />
            <FieldHint>{page.isSystem ? s('systemHint') : s('pathHint')}</FieldHint>
          </div>
          <div>
            <Label htmlFor="page-template">{s('template')}</Label>
            <NativeSelect
              id="page-template"
              value={template}
              onChange={(e) => setTemplate(e.target.value as CmsTemplate)}
            >
              {CMS_TEMPLATES.map((value) => (
                <option key={value} value={value}>
                  {templates(value)}
                </option>
              ))}
            </NativeSelect>
          </div>
          <DialogFooter>
            <Button type="submit" variant="primary" disabled={busy || title.trim() === ''}>
              {s('save')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

// ---- Traducción -----------------------------------------------------------------------------------------------------

export function TranslateDialog({
  open,
  onOpenChange,
  page,
  translations,
  flush,
}: {
  open: boolean;
  onOpenChange: (open: boolean) => void;
  page: CmsPageRow;
  translations: readonly CmsTranslation[];
  flush: () => Promise<boolean>;
}) {
  const t = useTranslations('cms.editor');
  const d = useTranslations('cms.editor.translateDialog');
  const locales = useTranslations('cms.pages.locale');
  const message = useActionMessage();
  const router = useRouter();
  const [busy, setBusy] = useState<Locale | null>(null);

  const create = async (target: Locale) => {
    setBusy(target);
    if (!(await flush())) {
      setBusy(null);
      return;
    }
    const result = await translatePageAction(page.id, target);
    setBusy(null);
    if (!result.ok) {
      toast.error(message(result));
      return;
    }
    onOpenChange(false);
    router.push(`/admin/cms/${result.value.pageId}`);
  };

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent closeLabel={t('close')}>
        <DialogHeader title={d('title')} description={d('description')} />
        <ul className="space-y-2">
          {LOCALES.filter((locale) => locale !== page.locale).map((locale) => {
            const existing = translations.find((tr) => tr.locale === locale);
            return (
              <li
                key={locale}
                className="flex items-center justify-between gap-3 rounded-xl border border-line px-3 py-2.5"
              >
                <span className="text-sm font-medium text-ink">
                  {locales(locale)}
                  {existing && <span className="ml-2 text-xs text-stone">{existing.path}</span>}
                </span>
                {existing ? (
                  <Button asChild size="sm" variant="secondary">
                    <Link href={`/admin/cms/${existing.pageId}`}>
                      {d('open', { locale: locales(locale) })}
                    </Link>
                  </Button>
                ) : (
                  <Button
                    type="button"
                    size="sm"
                    variant="primary"
                    disabled={busy !== null}
                    onClick={() => void create(locale)}
                  >
                    {busy === locale ? d('creating') : d('create', { locale: locales(locale) })}
                  </Button>
                )}
              </li>
            );
          })}
        </ul>
      </DialogContent>
    </Dialog>
  );
}

// ---- Conflicto de versión -------------------------------------------------------------------------------------------

function blockTitles(data: CmsPuckData, locale: 'es' | 'en'): string[] {
  return data.content.map((block) => {
    const props = block.props as Record<string, unknown>;
    const title = [props['title'], props['text'], props['label']].find(
      (value): value is string => typeof value === 'string' && value.trim() !== '',
    );
    return `${blockLabel(block.type, locale)}${title ? ` — ${title.slice(0, 60)}` : ''}`;
  });
}

export function ConflictDialog({
  conflict,
  pageId,
  getMine,
  onReload,
  onKeepMine,
}: {
  conflict: Conflict | null;
  pageId: string;
  /** Contenido actual del editor (se lee al comparar). */
  getMine: () => CmsPuckData;
  onReload: () => void;
  onKeepMine: () => void;
}) {
  const t = useTranslations('cms.editor');
  const c = useTranslations('cms.editor.conflict');
  const locale = useLocale() as 'es' | 'en';
  const [compared, setCompared] = useState<{ theirs: CmsPuckData; mine: CmsPuckData } | null>(null);

  const compare = async () => {
    if (!conflict) return;
    const result = await getVersionAction(pageId, conflict.current);
    if (result.ok) setCompared({ theirs: puckDataOf(result.value.content), mine: getMine() });
  };

  return (
    <Dialog open={conflict !== null}>
      <DialogContent
        closeLabel={t('close')}
        className="max-w-2xl"
        onEscapeKeyDown={(event) => event.preventDefault()}
        onPointerDownOutside={(event) => event.preventDefault()}
      >
        <DialogHeader
          title={c('title')}
          description={
            conflict
              ? c('description', { current: conflict.current, base: conflict.base })
              : undefined
          }
        />
        {compared && (
          <div>
            <p className="mb-2 text-sm text-stone">{c('comparing')}</p>
            <div className="grid gap-3 sm:grid-cols-2">
              {[
                { title: c('theirs'), list: blockTitles(compared.theirs, locale) },
                { title: c('mine'), list: blockTitles(compared.mine, locale) },
              ].map((column) => (
                <div key={column.title} className="rounded-xl border border-line p-3">
                  <p className="text-sm font-semibold text-ink">
                    {column.title} · {c('blocks', { count: column.list.length })}
                  </p>
                  <ol className="mt-2 list-decimal space-y-1 pl-5 text-xs text-stone">
                    {column.list.map((item, i) => (
                      <li key={i}>{item}</li>
                    ))}
                  </ol>
                </div>
              ))}
            </div>
          </div>
        )}
        <p className="text-xs text-stone">{c('keepHint')}</p>
        <DialogFooter className="flex-wrap">
          {!compared && (
            <Button type="button" variant="ghost" onClick={() => void compare()}>
              {c('compare')}
            </Button>
          )}
          <Button type="button" variant="secondary" onClick={onKeepMine}>
            {c('keep')}
          </Button>
          <Button type="button" variant="primary" onClick={onReload}>
            {c('reload')}
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}

// ---- Problemas del contenido ----------------------------------------------------------------------------------------

const ISSUE_KEYS = ['unsafe_url', 'embed_not_allowed', 'invalid_anchor', 'too_long'] as const;

export function IssuesPanel({
  issues,
  onClose,
}: {
  issues: readonly ContentIssue[];
  onClose: () => void;
}) {
  const t = useTranslations('cms.issues');
  const editor = useTranslations('cms.editor');
  const locale = useLocale() as 'es' | 'en';
  // Los mensajes de zod/la API son técnicos: se traducen a los motivos conocidos y, si no, a uno genérico.
  const describe = (issue: ContentIssue) => {
    const key = ISSUE_KEYS.find((k) => issue.message.includes(k));
    if (key) return t(key);
    return /too.?(big|long)|<=|max/i.test(issue.message) ? t('too_long') : t('other');
  };
  return (
    <div
      role="alert"
      className="flex items-start gap-3 border-b border-warning/30 bg-warning/8 px-4 py-3 text-sm text-ink"
    >
      <AlertTriangle aria-hidden="true" className="mt-0.5 size-4 shrink-0 text-warning" />
      <div className="min-w-0 flex-1">
        <p className="font-semibold">{editor('invalid')}</p>
        <ul className="mt-1 space-y-0.5 text-xs">
          {issues.map((issue, i) => (
            <li key={`${issue.path}-${i}`}>
              {issue.blockType && (
                <strong>{t('block', { block: blockLabel(issue.blockType, locale) })}: </strong>
              )}
              {describe(issue)} <code className="text-stone">{issue.path}</code>
            </li>
          ))}
        </ul>
      </div>
      <Button
        type="button"
        size="icon-sm"
        variant="ghost"
        onClick={onClose}
        aria-label={editor('close')}
      >
        <X />
      </Button>
    </div>
  );
}
