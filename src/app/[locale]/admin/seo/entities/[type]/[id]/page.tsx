import { ArrowLeft, ExternalLink } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { notFound } from 'next/navigation';
import { CATALOG_ENTITY_TYPES, type CatalogEntityType } from '@/application/read-models/seo-admin';
import { PageHeader } from '@/components/panel/page-header';
import { SeoEditor } from '@/components/seo/editor/seo-editor';
import { Button } from '@/components/ui/button';
import { cn } from '@/components/ui/cn';
import { LOCALES, isLocale, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { first, type SearchParams } from '@/web/panel/table-query';
import { requireSeoUser } from '@/web/seo/access';
import { findCatalogEntity } from '@/web/seo/catalog-entities';
import { buildEditorContext } from '@/web/seo/editor-context';
import { toFormValues } from '@/web/seo/form';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['seo.nav.entities', 'panel.nav.seo']);

type Props = {
  params: Promise<{ locale: Locale; type: string; id: string }>;
  searchParams: Promise<SearchParams>;
};

/**
 * SEO de una entidad del catálogo en un idioma: los mismos campos y vistas previas que el panel del builder, con el
 * análisis solo de metadatos (el contenido de estas páginas vive en código).
 */
export default async function SeoEntityPage({ params, searchParams }: Props) {
  const { locale, type: rawType, id: rawId } = await params;
  setRequestLocale(locale);
  const type = CATALOG_ENTITY_TYPES.find((candidate) => candidate === rawType) as
    CatalogEntityType | undefined;
  const id = decodeURIComponent(rawId);
  if (!type || !/^[a-z0-9-]{1,64}$/i.test(id)) notFound();
  const user = await requireSeoUser(locale, `/admin/seo/entities/${type}/${id}`);
  const query = await searchParams;
  const requested = first(query['locale']);
  const editLocale: Locale = requested && isLocale(requested) ? requested : locale;

  const t = await getTranslations('seo.admin.entity');
  const types = await getTranslations('seo.entityTypes');
  const { seo } = await getContainer();

  const found = await findCatalogEntity(type, id, editLocale);
  if (!found) notFound();
  const { entity, vars } = found;
  const [meta, resolved] = await Promise.all([
    seo.getMeta(type, entity.id, editLocale),
    seo.resolveEntity(entity.resolveQuery(editLocale)).catch(() => null),
  ]);
  if (!meta) notFound();
  const publicPath = `/${editLocale}${entity.pathFor(editLocale)}`;
  const context = await buildEditorContext({
    seo,
    user,
    entityType: type,
    entityId: entity.id,
    locale: editLocale,
    meta,
    publicPath,
    vars,
    resolved,
  });

  return (
    <>
      <PageHeader
        eyebrow={types(type)}
        title={entity.label}
        description={t('description')}
        actions={
          <>
            <Button asChild variant="ghost" size="sm">
              <Link href={{ pathname: '/admin/seo/entities', query: { type } }}>
                <ArrowLeft aria-hidden="true" />
                {t('back')}
              </Link>
            </Button>
            <Button asChild variant="secondary" size="sm">
              <a href={publicPath} target="_blank" rel="noopener">
                <ExternalLink aria-hidden="true" />
                {t('view')}
              </a>
            </Button>
          </>
        }
      >
        <nav aria-label={t('localeLabel')} className="mt-5 flex gap-2">
          {LOCALES.map((l) => (
            <Link
              key={l}
              href={{
                pathname: `/admin/seo/entities/${type}/${encodeURIComponent(entity.id)}`,
                query: { locale: l },
              }}
              aria-current={l === editLocale ? 'page' : undefined}
              className={cn(
                'inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-medium transition-colors',
                l === editLocale
                  ? 'border-night bg-night text-cream'
                  : 'border-line bg-white text-stone hover:border-brand-300 hover:text-ink',
              )}
            >
              {t(`locales.${l}`)}
            </Link>
          ))}
        </nav>
      </PageHeader>

      <SeoEditor
        key={`${type}:${entity.id}:${editLocale}`}
        context={context}
        initialValues={toFormValues(meta)}
        mode="entity"
        layout="wide"
      />
    </>
  );
}
