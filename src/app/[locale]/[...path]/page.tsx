import type { Metadata } from 'next';
import { setRequestLocale } from 'next-intl/server';
import { notFound } from 'next/navigation';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { isLocale } from '@/domain/shared/types';
import { cmsMetadata, loadCmsPage, requireCmsPage } from '@/web/cms/page';
import { pathFromSegments } from '@/web/cms/paths';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: string; path: string[] }> };

/**
 * Páginas del builder (`/{idioma}{ruta}`, hasta 4 niveles). Las carpetas de `src/app/[locale]` ganan siempre (son rutas
 * estáticas o reservadas); aquí llegan las de 1 nivel (`/es/nosotros`) y las de 3–4. Las de 2 niveles las recibe
 * `[type]/[slug]`, que delega al CMS cuando el primer segmento no es un tipo de aliado (docs/research/03 §6.2).
 */
export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale, path } = await params;
  if (!isLocale(locale)) return {};
  const loaded = await loadCmsPage(locale, pathFromSegments(path));
  return loaded.kind === 'page' ? cmsMetadata(loaded) : {};
}

export default async function CmsCatchAllPage({ params }: Props) {
  const { locale, path } = await params;
  if (!isLocale(locale)) notFound();
  setRequestLocale(locale);
  const { page, preview } = await requireCmsPage(locale, pathFromSegments(path));
  return <CmsPageView page={page} preview={preview} />;
}
