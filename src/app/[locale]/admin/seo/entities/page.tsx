import { ExternalLink, PencilLine } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { SeoMeta } from '@/application/read-models/seo-admin';
import { CATALOG_ENTITY_TYPES, type CatalogEntityType } from '@/application/read-models/seo-admin';
import { EmptyState } from '@/components/panel/empty-state';
import { PageHeader } from '@/components/panel/page-header';
import { SeoTabs } from '@/components/seo/admin/seo-tabs';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { cn } from '@/components/ui/cn';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { first, type SearchParams } from '@/web/panel/table-query';
import { requireSeoUser } from '@/web/seo/access';
import { listCatalogEntities } from '@/web/seo/catalog-entities';
import { mapLimited } from '@/web/seo/sitemap-entries';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['seo.nav.entities', 'panel.nav.seo']);

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const PER_PAGE = 20;

const scoreTone = (score: number | null): BadgeTone =>
  score === null ? 'neutral' : score >= 70 ? 'success' : score >= 45 ? 'warning' : 'danger';

/**
 * SEO de entidades del catálogo: aliados, zonas, ocasiones y el listado, con el estado de sus metadatos por idioma
 * (propios o de plantilla, puntaje, fuera de Google) y el enlace para editarlos.
 */
export default async function SeoEntitiesPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireSeoUser(locale, '/admin/seo/entities');
  const t = await getTranslations('seo.admin.entities');
  const types = await getTranslations('seo.entityTypes');
  const query = await searchParams;
  const typeParam = first(query['type']);
  const type: CatalogEntityType =
    CATALOG_ENTITY_TYPES.find((candidate) => candidate === typeParam) ?? 'zone';
  const page = Math.max(1, Number(first(query['page'])) || 1);

  const header = (
    <PageHeader eyebrow={t('eyebrow')} title={t('title')} description={t('description')}>
      <SeoTabs user={user} />
    </PageHeader>
  );
  const { seo } = await getContainer();

  const all = await listCatalogEntities(type, locale);
  const total = all.length;
  const visible = all.slice((page - 1) * PER_PAGE, page * PER_PAGE);
  const metas = await mapLimited(
    visible.flatMap((entity) => LOCALES.map((l) => ({ entity, locale: l }))),
    6,
    async ({ entity, locale: l }) => ({
      key: `${entity.id}:${l}`,
      meta: await seo.getMeta(type, entity.id, l).catch((): SeoMeta | null => null),
    }),
  );
  const metaFor = new Map(metas.map((m) => [m.key, m.meta]));
  const pages = Math.max(1, Math.ceil(total / PER_PAGE));

  return (
    <>
      {header}

      <nav aria-label={t('typesLabel')} className="mb-5 flex flex-wrap gap-2">
        {CATALOG_ENTITY_TYPES.map((candidate) => (
          <Link
            key={candidate}
            href={{ pathname: '/admin/seo/entities', query: { type: candidate } }}
            aria-current={candidate === type ? 'page' : undefined}
            className={cn(
              'inline-flex min-h-10 items-center rounded-full border px-4 text-sm font-medium transition-colors',
              candidate === type
                ? 'border-night bg-night text-cream'
                : 'border-line bg-white text-stone hover:border-brand-300 hover:text-ink',
            )}
          >
            {types(`${candidate}Plural`)}
          </Link>
        ))}
      </nav>

      {visible.length === 0 ? (
        <EmptyState title={t('empty')} description={t('emptyHint')} />
      ) : (
        <div className="overflow-x-auto rounded-2xl border border-line bg-white">
          <table className="w-full min-w-[720px] text-left text-sm">
            <caption className="sr-only">{t('caption', { type: types(`${type}Plural`) })}</caption>
            <thead className="border-b border-line bg-cream/60 text-xs tracking-wide text-stone uppercase">
              <tr>
                <th scope="col" className="px-4 py-3 font-semibold">
                  {t('columns.entity')}
                </th>
                {LOCALES.map((l) => (
                  <th key={l} scope="col" className="px-4 py-3 font-semibold">
                    {t('columns.locale', { locale: l.toUpperCase() })}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {visible.map((entity) => (
                <tr key={entity.id} className="align-top">
                  <td className="px-4 py-3.5">
                    <p className="font-medium text-ink">{entity.label}</p>
                    <a
                      href={`/${locale}${entity.pathFor(locale)}`}
                      target="_blank"
                      rel="noopener"
                      className="mt-0.5 inline-flex items-center gap-1 text-xs text-stone hover:text-brand-700"
                    >
                      {entity.pathFor(locale)}
                      <ExternalLink className="size-3" aria-hidden="true" />
                      <span className="sr-only">{t('opensNewTab')}</span>
                    </a>
                  </td>
                  {LOCALES.map((l) => {
                    const meta = metaFor.get(`${entity.id}:${l}`) ?? null;
                    return (
                      <td key={l} className="px-4 py-3.5">
                        <div className="flex flex-wrap items-center gap-1.5">
                          {meta === null ? (
                            <Badge tone="neutral">{t('status.unknown')}</Badge>
                          ) : (
                            <>
                              <Badge tone={meta.exists && meta.seoTitle ? 'gold' : 'neutral'}>
                                {meta.exists && meta.seoTitle
                                  ? t('status.custom')
                                  : t('status.template')}
                              </Badge>
                              {meta.scoreSeo !== null && (
                                <Badge tone={scoreTone(meta.scoreSeo)}>
                                  {t('status.score', { score: meta.scoreSeo })}
                                </Badge>
                              )}
                              {!meta.robotsIndex && <Badge tone="danger">noindex</Badge>}
                              {meta.focusKeyphrase && (
                                <span className="text-xs text-stone">«{meta.focusKeyphrase}»</span>
                              )}
                            </>
                          )}
                        </div>
                        <Link
                          href={{
                            pathname: `/admin/seo/entities/${type}/${encodeURIComponent(entity.id)}`,
                            query: { locale: l },
                          }}
                          className="mt-2 inline-flex min-h-9 items-center gap-1.5 rounded-lg text-xs font-semibold text-brand-700 hover:underline"
                        >
                          <PencilLine className="size-3.5" aria-hidden="true" />
                          {t('edit', { locale: l.toUpperCase() })}
                        </Link>
                      </td>
                    );
                  })}
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {pages > 1 && (
        <nav
          aria-label={t('pagination')}
          className="mt-4 flex items-center justify-between text-sm"
        >
          <p className="text-stone">{t('pageOf', { page, pages, total })}</p>
          <div className="flex gap-2">
            {page > 1 && (
              <Link
                href={{ pathname: '/admin/seo/entities', query: { type, page: page - 1 } }}
                className="rounded-lg border border-line bg-white px-3 py-1.5 hover:border-brand-300"
              >
                {t('previous')}
              </Link>
            )}
            {page < pages && (
              <Link
                href={{ pathname: '/admin/seo/entities', query: { type, page: page + 1 } }}
                className="rounded-lg border border-line bg-white px-3 py-1.5 hover:border-brand-300"
              >
                {t('next')}
              </Link>
            )}
          </div>
        </nav>
      )}
    </>
  );
}
