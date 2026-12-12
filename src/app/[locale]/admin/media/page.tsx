import { getTranslations, setRequestLocale } from 'next-intl/server';
import { MediaBrowser } from '@/components/cms/media/media-browser';
import { PageHeader } from '@/components/panel/page-header';
import type { Locale } from '@/domain/shared/types';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.media');

type Props = { params: Promise<{ locale: Locale }> };

/**
 * Contenido › Medios: biblioteca con carpetas, cuadrícula o lista, subida múltiple con arrastrar y soltar, textos por
 * idioma, punto focal, usos y borrado (bloqueado si el archivo se usa). Sesión con rol `editor` o `admin`.
 */
export default async function MediaLibraryPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/media', ['admin', 'editor']);
  const t = await getTranslations('cms.media');

  return (
    <>
      <PageHeader title={t('title')} description={t('description')} />
      <MediaBrowser mode="library" accept="any" />
    </>
  );
}
