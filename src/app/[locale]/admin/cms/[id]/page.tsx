import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { notFound } from 'next/navigation';
import { cache } from 'react';
import { PageEditor } from '@/components/cms/editor/page-editor';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { blocksOf, puckDataOf } from '@/web/cms/content';
import { dynamicNeeds, loadDynamicData } from '@/web/cms/dynamic-data';
import { mediaRefsFor } from '@/web/cms/media-ref';
import { requireUser } from '@/web/session';
import { siteUrl } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: Locale; id: string }> };

/** La página se lee una sola vez por petición: la comparten el título de la pestaña y el editor. */
const loadPage = cache(async (id: string) => (await getContainer()).cms.getPage(id));

/** «Nosotros · Contenido · Administración · ChefConnectMX» (sin sesión o si la página no existe, solo «Contenido»). */
export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale, id } = await params;
  const t = await getTranslations({ locale, namespace: 'panel.nav' });
  const detail = await loadPage(id).catch(() => null);
  return {
    title: detail ? `${detail.page.title} · ${t('content')}` : t('content'),
    robots: { index: false, follow: false },
  };
}

/**
 * Editor de una página del CMS: verifica sesión y rol (`editor`/`admin`) en el servidor, lee la página, sus medios y los
 * datos dinámicos de sus bloques, y monta Puck (componente de cliente) a pantalla completa. El token de la API nunca llega
 * al navegador: el editor guarda y publica con Server Actions.
 */
export default async function CmsEditorPage({ params }: Props) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  await requireUser(locale, `/admin/cms/${id}`, ['admin', 'editor']);

  const { cms, catalog, mediaBaseUrl } = await getContainer();
  const detail = await loadPage(id);
  if (!detail) notFound();

  const data = puckDataOf(detail.draft?.content, detail.page.title);
  const [media, zones, dynamicData] = await Promise.all([
    mediaRefsFor(cms, detail.draft, detail.page.locale),
    catalog.listZones().catch(() => []),
    loadDynamicData(dynamicNeeds(blocksOf(data)), detail.page.locale),
  ]);

  return (
    <PageEditor
      detail={detail}
      media={media}
      mediaBaseUrl={mediaBaseUrl}
      siteOrigin={siteUrl()}
      zones={zones.map((zone) => ({ slug: zone.slug, name: zone.name }))}
      dynamic={dynamicData}
    />
  );
}
