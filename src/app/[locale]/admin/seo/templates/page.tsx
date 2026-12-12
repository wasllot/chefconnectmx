import { FileWarning } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { CATALOG_ENTITY_TYPES } from '@/application/read-models/seo-admin';
import { EmptyState } from '@/components/panel/empty-state';
import { PageHeader } from '@/components/panel/page-header';
import { SeoTabs } from '@/components/seo/admin/seo-tabs';
import { TemplatesEditor, type TemplateRow } from '@/components/seo/admin/templates-editor';
import type { TemplateVars } from '@/domain/seo/templates';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { requireSeoUser } from '@/web/seo/access';
import { findCatalogEntity, listCatalogEntities } from '@/web/seo/catalog-entities';
import { settingsOrDefaults } from '@/web/seo/editor-context';
import { SITE_NAME } from '@/web/site';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['seo.nav.templates', 'panel.nav.seo']);

type Props = { params: Promise<{ locale: Locale }> };

/** Plantillas SEO por tipo e idioma (solo `admin`), con vista previa sobre datos reales del catálogo. */
export default async function SeoTemplatesPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireSeoUser(locale, '/admin/seo/templates', { adminOnly: true });
  const t = await getTranslations('seo.admin.templates');

  const header = (
    <PageHeader eyebrow={t('eyebrow')} title={t('title')} description={t('description')}>
      <SeoTabs user={user} />
    </PageHeader>
  );
  const { seo } = await getContainer();

  const [result, settings] = await Promise.all([
    seo.templates().catch(() => null),
    settingsOrDefaults(seo),
  ]);
  if (!result || !result.ok) {
    return (
      <>
        {header}
        <EmptyState icon={FileWarning} title={t('loadFailed')} />
      </>
    );
  }

  // Ejemplos reales: la primera entidad de cada tipo, en cada idioma.
  const year = String(new Date().getFullYear());
  const samples: Record<string, TemplateVars> = {};
  for (const l of LOCALES) {
    const sample = await getTranslations({ locale: l, namespace: 'seo.admin.templates.sample' });
    samples[`page:${l}`] = {
      title: sample('pageTitle'),
      excerpt: sample('pageExcerpt'),
      page: '',
      currentyear: year,
    };
    for (const type of CATALOG_ENTITY_TYPES) {
      const firstEntity = (await listCatalogEntities(type, l).catch(() => []))[0];
      const found = firstEntity
        ? await findCatalogEntity(type, firstEntity.id, l).catch(() => null)
        : null;
      samples[`${type}:${l}`] = {
        ...(found?.vars ?? { title: sample('pageTitle') }),
        currentyear: year,
      };
    }
  }

  const rows: TemplateRow[] = result.value.map((template) => ({
    entityType: template.entityType,
    locale: template.locale,
    titleTpl: template.titleTpl,
    descriptionTpl: template.descriptionTpl ?? '',
    ogTitleTpl: template.ogTitleTpl ?? '',
    ogDescriptionTpl: template.ogDescriptionTpl ?? '',
    robotsIndex: template.robotsDefault.index,
    robotsFollow: template.robotsDefault.follow,
    schemaType: template.schemaType,
    isDefault: template.isDefault,
  }));

  return (
    <>
      {header}
      <TemplatesEditor
        templates={rows}
        samples={samples}
        siteName={settings?.siteName || SITE_NAME}
        separator={settings?.separator || '·'}
      />
    </>
  );
}
