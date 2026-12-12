'use client';

import { Globe, Loader2, PlugZap, RotateCcw } from 'lucide-react';
import { useTranslations } from 'next-intl';
import { useEffect, useState } from 'react';
import { Button } from '@/components/ui/button';
import type { SeoDocument } from '@/domain/seo/document';
import type { Locale } from '@/domain/shared/types';
import { loadPageSeoAction, type PageSeoData } from '@/web/seo/actions';
import { useErrorMessage } from './editor/parts';
import { SeoEditor } from './editor/seo-editor';

export interface SeoPanelProps {
  /** Página del builder cuyo SEO se edita (entidad `page` de `seo_meta`). */
  readonly pageId: string;
  readonly locale: Locale;
  /**
   * Devuelve el documento a analizar con el contenido actual del editor (aunque no esté guardado). El panel lo pide
   * cuando cambia el contenido o los campos SEO, con un retardo para no analizar en cada tecla.
   */
  readonly getDocument: () => SeoDocument;
  /** Cambia cada vez que cambia el contenido del editor: el panel vuelve a analizar al verlo cambiar. */
  readonly revision: number;
}

type LoadState =
  | { readonly status: 'loading' }
  | { readonly status: 'ready'; readonly data: PageSeoData }
  | { readonly status: 'error'; readonly message: string };

/**
 * Panel SEO del editor de páginas (pestaña lateral del builder): campos de `seo_meta`, análisis SEO y de legibilidad con
 * semáforo, vistas previas de Google y redes sociales. El builder (F2) lo monta; el módulo SEO (F3) lo implementa.
 *
 * Contrato entre los dos: las props no cambian sin acordarlo.
 */
export function SeoPanel({ pageId, locale, getDocument, revision }: SeoPanelProps) {
  const t = useTranslations('seo.panel');
  const errorMessage = useErrorMessage();
  const [state, setState] = useState<LoadState>({ status: 'loading' });
  const [attempt, setAttempt] = useState(0);

  useEffect(() => {
    let cancelled = false;
    void loadPageSeoAction(pageId, locale)
      .then((result) => {
        if (cancelled) return;
        setState(
          result.ok
            ? { status: 'ready', data: result.value }
            : {
                status: 'error',
                message: errorMessage(result.code, result.reason),
              },
        );
      })
      .catch(() => {
        if (!cancelled) {
          setState({
            status: 'error',
            message: errorMessage('invariant_violation'),
          });
        }
      });
    return () => {
      cancelled = true;
    };
    // `errorMessage` cambia en cada render; solo se vuelve a cargar al cambiar de página, idioma o al reintentar.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [pageId, locale, attempt]);

  if (state.status === 'loading') {
    return (
      <p className="flex items-center gap-2 px-1 py-6 text-sm text-stone" role="status">
        <Loader2 className="size-4 animate-spin" aria-hidden="true" />
        {t('loading')}
      </p>
    );
  }

  if (state.status === 'error') {
    return (
      <div className="rounded-2xl border border-dashed border-line bg-white/70 px-4 py-6 text-center">
        <PlugZap className="mx-auto mb-3 size-5 text-brand-700" aria-hidden="true" />
        <p className="text-sm font-semibold text-ink">{t('loadFailed')}</p>
        <p className="mt-1 text-xs text-stone">{state.message}</p>
        <Button
          type="button"
          variant="secondary"
          size="sm"
          className="mt-4"
          onClick={() => {
            setState({ status: 'loading' });
            setAttempt((n) => n + 1);
          }}
        >
          <RotateCcw aria-hidden="true" />
          {t('retry')}
        </Button>
      </div>
    );
  }

  const { data } = state;
  const header = (
    <div className="flex items-start gap-2.5 rounded-2xl border border-line bg-cream/70 px-3.5 py-3 text-xs text-stone">
      <Globe className="mt-0.5 size-4 shrink-0 text-brand-700" aria-hidden="true" />
      <div className="min-w-0">
        <p className="truncate font-medium text-ink">{data.page.publicPath}</p>
        <p>
          {t(
            `status.${data.page.status === 'published' || data.page.status === 'scheduled' ? data.page.status : 'draft'}`,
          )}
          {' · '}
          {data.page.translations.length > 0
            ? t('translations', {
                locales: data.page.translations.map((tr) => tr.locale.toUpperCase()).join(', '),
              })
            : t('noTranslation')}
        </p>
      </div>
    </div>
  );

  return (
    <SeoEditor
      key={`${pageId}:${locale}`}
      context={data.context}
      initialValues={data.values}
      mode="page"
      layout="narrow"
      getDocument={getDocument}
      revision={revision}
      header={header}
    />
  );
}
