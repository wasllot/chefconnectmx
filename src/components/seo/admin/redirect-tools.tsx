'use client';

import { FileUp, Loader2, Route, TriangleAlert } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useActionState, useId, useState } from 'react';
import { keepFieldsOnSubmit } from '@/components/keep-fields-on-submit';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogFooter,
  DialogHeader,
  DialogTrigger,
} from '@/components/ui/dialog';
import { FieldHint, Input, Label, NativeSelect } from '@/components/ui/field';
import { readRedirectCsv, type CsvReadResult } from '@/domain/seo/redirect-csv';
import { LOCALES } from '@/domain/shared/types';
import {
  importRedirectsAction,
  testRedirectAction,
  type ImportState,
  type TesterState,
} from '@/web/seo/actions';
import { useErrorMessage } from '../editor/parts';

/**
 * Importación de redirecciones desde CSV: el archivo se lee primero en el navegador (vista previa con los errores por
 * línea, sin subir nada) y después la API lo importa con las mismas reglas que una redirección manual.
 */
export function ImportRedirectsDialog() {
  const t = useTranslations('seo.admin.redirects.import');
  const dialog = useTranslations('panel.dialog');
  const errorMessage = useErrorMessage();
  const id = useId();
  const [open, setOpen] = useState(false);
  const [preview, setPreview] = useState<CsvReadResult | null>(null);
  const [state, formAction, pending] = useActionState<ImportState, FormData>(
    importRedirectsAction,
    {
      status: 'idle',
    },
  );

  const read = async (file: File | undefined) => {
    if (!file) return setPreview(null);
    setPreview(readRedirectCsv(await file.text()));
  };

  return (
    <Dialog
      open={open}
      onOpenChange={(next) => {
        setOpen(next);
        if (!next) setPreview(null);
      }}
    >
      <DialogTrigger asChild>
        <Button type="button" variant="secondary" size="sm">
          <FileUp aria-hidden="true" />
          {t('trigger')}
        </Button>
      </DialogTrigger>
      <DialogContent closeLabel={dialog('close')} className="max-w-xl">
        <DialogHeader title={t('title')} description={t('description')} />
        <form action={formAction} onSubmit={keepFieldsOnSubmit(formAction)} className="space-y-4">
          <div>
            <Label htmlFor={`${id}-file`}>{t('file')}</Label>
            <Input
              id={`${id}-file`}
              name="file"
              type="file"
              accept=".csv,text/csv"
              required
              className="h-auto py-2"
              onChange={(event) => void read(event.target.files?.[0])}
            />
            <FieldHint>{t('fileHint')}</FieldHint>
          </div>

          {preview && !preview.ok && (
            <p role="alert" className="text-sm text-danger">
              {t(`problems.${preview.problem}`)}
            </p>
          )}
          {preview?.ok && (
            <div className="rounded-xl border border-line bg-cream/60 p-3 text-sm">
              <p className="font-medium text-ink">
                {t('previewSummary', { rows: preview.rows.length, errors: preview.errors.length })}
              </p>
              <p className="mt-0.5 text-xs text-stone">
                {t('previewFormat', {
                  delimiter: preview.delimiter,
                  header: preview.hasHeader ? 'yes' : 'no',
                })}
              </p>
              {preview.rows.length > 0 && (
                <ul className="mt-2 max-h-32 space-y-1 overflow-auto font-mono text-[0.6875rem] text-ink">
                  {preview.rows.slice(0, 5).map((row) => (
                    <li key={row.line} className="truncate">
                      {row.source} → {row.target || '∅'} ({row.statusCode}
                      {row.matchType !== 'exact' ? `, ${row.matchType}` : ''})
                    </li>
                  ))}
                </ul>
              )}
              {preview.errors.length > 0 && (
                <ul className="mt-2 max-h-28 space-y-1 overflow-auto text-xs text-danger">
                  {preview.errors.slice(0, 8).map((error) => (
                    <li key={error.line}>
                      {t(`rowProblems.${error.problem}`, { line: error.line, value: error.value })}
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}

          {state.status === 'error' && (
            <p role="alert" className="text-sm text-danger">
              {errorMessage(state.code ?? 'validation_failed', state.reason)}
            </p>
          )}
          {state.status === 'done' && state.report && (
            <div
              role="status"
              className="rounded-xl border border-success/25 bg-success/5 p-3 text-sm"
            >
              <p className="font-medium text-success">
                {t('report', {
                  created: state.report.created,
                  skipped: state.report.skipped,
                  errors: state.report.errors.length,
                })}
              </p>
              {state.report.errors.length > 0 && (
                <ul className="mt-2 max-h-28 space-y-1 overflow-auto text-xs text-danger">
                  {state.report.errors.slice(0, 10).map((error) => (
                    <li key={error.line}>
                      {t('reportError', { line: error.line, message: error.message })}
                    </li>
                  ))}
                </ul>
              )}
            </div>
          )}

          <DialogFooter>
            <Button type="button" variant="ghost" onClick={() => setOpen(false)}>
              {dialog('close')}
            </Button>
            <Button
              type="submit"
              variant="primary"
              disabled={pending || (preview !== null && (!preview.ok || preview.rows.length === 0))}
            >
              {pending && <Loader2 className="animate-spin" aria-hidden="true" />}
              {t('submit')}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  );
}

/** Probador de URL: la cadena de redirecciones que seguiría una ruta, con aviso de bucles y cadenas largas. */
export function RedirectTester() {
  const t = useTranslations('seo.admin.redirects.tester');
  const codes = useTranslations('seo.admin.redirects.codes');
  const errorMessage = useErrorMessage();
  const id = useId();
  const [state, formAction, pending] = useActionState<TesterState, FormData>(testRedirectAction, {
    status: 'idle',
  });
  const chain = state.trace?.chain ?? [];

  return (
    <section
      aria-labelledby={`${id}-title`}
      className="rounded-2xl border border-line bg-white p-5"
    >
      <h2 id={`${id}-title`} className="flex items-center gap-2 text-base font-semibold text-ink">
        <Route className="size-4 text-brand-700" aria-hidden="true" />
        {t('title')}
      </h2>
      <p className="mt-1 text-sm text-stone">{t('description')}</p>
      <form
        action={formAction}
        onSubmit={keepFieldsOnSubmit(formAction)}
        className="mt-4 flex flex-wrap items-end gap-3"
      >
        <div className="min-w-[14rem] flex-1">
          <Label htmlFor={`${id}-path`}>{t('path')}</Label>
          <Input
            id={`${id}-path`}
            name="path"
            required
            maxLength={500}
            placeholder="/our-chefs/"
            className="font-mono text-xs"
          />
        </div>
        <div className="w-36">
          <Label htmlFor={`${id}-locale`}>{t('locale')}</Label>
          <NativeSelect id={`${id}-locale`} name="locale" defaultValue="">
            <option value="">{t('noLocale')}</option>
            {LOCALES.map((l) => (
              <option key={l} value={l}>
                /{l}
              </option>
            ))}
          </NativeSelect>
        </div>
        <Button type="submit" variant="dark" disabled={pending}>
          {pending && <Loader2 className="animate-spin" aria-hidden="true" />}
          {t('submit')}
        </Button>
      </form>

      <div aria-live="polite" className="mt-4">
        {state.status === 'error' && (
          <p className="text-sm text-danger">{errorMessage(state.code ?? 'validation_failed')}</p>
        )}
        {state.status === 'done' && state.trace && (
          <div className="space-y-2">
            {chain.length === 0 ? (
              <p className="text-sm text-stone">{t('noMatch', { path: state.path ?? '' })}</p>
            ) : (
              <ol className="space-y-1.5 text-sm">
                {chain.map((hop, index) => (
                  <li key={`${hop.from}-${index}`} className="flex flex-wrap items-center gap-2">
                    <span className="text-xs text-stone">{index + 1}.</span>
                    <code className="rounded bg-cream px-1.5 py-0.5 text-xs">{hop.from}</code>
                    <span aria-hidden="true">→</span>
                    <Badge tone={hop.status >= 400 ? 'danger' : 'gold'}>
                      {codes(String(hop.status) as '301')}
                    </Badge>
                    <code className="rounded bg-cream px-1.5 py-0.5 text-xs">{hop.to || '∅'}</code>
                  </li>
                ))}
              </ol>
            )}
            {state.trace.loop && (
              <p className="flex items-center gap-1.5 text-sm font-medium text-danger">
                <TriangleAlert className="size-4" aria-hidden="true" />
                {t('loop')}
              </p>
            )}
            {!state.trace.loop && chain.length > 1 && (
              <p className="flex items-center gap-1.5 text-sm text-warning">
                <TriangleAlert className="size-4" aria-hidden="true" />
                {t('longChain', { hops: chain.length })}
              </p>
            )}
          </div>
        )}
      </div>
    </section>
  );
}
