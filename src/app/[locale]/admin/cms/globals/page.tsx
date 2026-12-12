import { getTranslations, setRequestLocale } from 'next-intl/server';
import {
  CMS_GLOBAL_KEYS,
  type CmsGlobalKey,
  type CmsGlobalState,
} from '@/application/read-models/cms';
import { GlobalsEditor } from '@/components/cms/globals/globals-editor';
import { PageHeader } from '@/components/panel/page-header';
import { isLocale, type Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['cms.pages.globals', 'panel.nav.content']);

type Props = {
  params: Promise<{ locale: Locale }>;
  searchParams: Promise<{ locale?: string | string[] }>;
};

/** Contenido › Encabezado, pie y aviso (globales por idioma, con borrador y publicación). */
export default async function CmsGlobalsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/cms/globals', ['admin', 'editor']);
  const t = await getTranslations('cms.globals');
  const requested = (await searchParams).locale;
  const contentLocale: Locale = isLocale(requested) ? requested : locale;

  const { cms } = await getContainer();
  const header = <PageHeader title={t('title')} description={t('description')} />;

  const states = Object.fromEntries(
    await Promise.all(
      CMS_GLOBAL_KEYS.map(async (key) => [key, await cms.getGlobal(key, contentLocale)] as const),
    ),
  ) as Record<CmsGlobalKey, CmsGlobalState | null>;

  return (
    <>
      {header}
      <GlobalsEditor locale={contentLocale} states={states} />
    </>
  );
}
