import { getTranslations } from 'next-intl/server';
import { ViewTransition } from 'react';
import type { CmsResolvedPage } from '@/application/read-models/cms';
import { SeoJsonLd } from '@/components/seo/seo-json-ld';
import { getContainer } from '@/infrastructure/container';
import { blocksOf } from '@/web/cms/content';
import { dynamicNeeds, loadDynamicData } from '@/web/cms/dynamic-data';
import { heroTone } from '@/web/cms/hero-tone';
import { publicPath } from '@/web/cms/paths';
import { siteUrl } from '@/web/site';
import { CmsBlocks } from '../blocks/views';
import type { BlockContext } from '../blocks/context';

/**
 * Página del builder pintada en el servidor (HTML real): los bloques del catálogo con sus datos dinámicos ya resueltos,
 * el JSON-LD de la página (módulo SEO) y, en vista previa, una barra discreta para salir.
 *
 * `data-hero` dice con qué tono abre la página (`heroTone`): el encabezado del sitio lo lee con CSS (`globals.css`) para
 * empezar transparente sobre un héroe oscuro, como en las páginas en código, desde el primer pintado y sin JavaScript.
 *
 * No usa el `<Render>` de Puck: el contenido es una lista plana de secciones (el catálogo no tiene slots), así que basta
 * un mapa tipo → componente, que admite datos asíncronos y no carga código del editor en el sitio público.
 */
export async function CmsPageView({ page, preview }: { page: CmsResolvedPage; preview: boolean }) {
  const blocks = blocksOf(page.content.puck);
  const [data, container] = await Promise.all([
    loadDynamicData(dynamicNeeds(blocks), page.locale),
    getContainer(),
  ]);
  const origin = siteUrl();
  const ctx: BlockContext = {
    locale: page.locale,
    siteOrigin: origin,
    mediaBaseUrl: container.mediaBaseUrl,
    media: page.media,
    data,
    editing: false,
  };
  const breadcrumbs = page.breadcrumbs.map((crumb) => ({
    name: crumb.name,
    url: `${origin}${publicPath(page.locale, crumb.path)}`,
  }));

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div data-cms-page={page.id} data-hero={heroTone(blocks)}>
        {!preview && <SeoJsonLd seo={page.seo} breadcrumbs={breadcrumbs} />}
        <CmsBlocks blocks={blocks} ctx={ctx} />
        {preview && <PreviewBar page={page} />}
      </div>
    </ViewTransition>
  );
}

/** Barra de vista previa: dice qué versión se ve y permite salir de Draft Mode. */
async function PreviewBar({ page }: { page: CmsResolvedPage }) {
  const t = await getTranslations('cms.preview');
  const exit = `/api/draft/disable?path=${encodeURIComponent(publicPath(page.locale, page.path))}`;
  return (
    <div
      role="status"
      className="tone-dark fixed inset-x-3 bottom-3 z-50 mx-auto flex max-w-xl flex-wrap items-center justify-between gap-3 rounded-full border border-brand-500/40 bg-night/95 px-5 py-2.5 text-sm text-cream shadow-2xl backdrop-blur"
    >
      <span className="flex items-center gap-2">
        <span aria-hidden="true" className="size-2 rounded-full bg-brand-400" />
        <strong className="font-semibold">{t('label')}</strong>
        <span className="text-cream/70">{t('version', { version: page.versionNo })}</span>
      </span>
      {/* Enlace normal (GET): sale de la vista previa sin JavaScript. */}
      <a href={exit} className="link-draw min-h-11 content-center font-semibold text-brand-300">
        {t('exit')}
      </a>
    </div>
  );
}
