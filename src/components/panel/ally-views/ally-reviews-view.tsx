import { CheckCircle2, Clock, Gauge, MessageSquareQuote, Star, Wallet } from 'lucide-react';
import { notFound } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import { REJECTION_REASONS } from '@/application/read-models/panels';
import { BarList } from '@/components/panel/charts/bar-list';
import { EmptyState } from '@/components/panel/empty-state';
import { dateOnly, decimal, duration, integer, money, percent } from '@/components/panel/format';
import { KpiCard } from '@/components/panel/kpi-card';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { RangePicker } from '@/components/panel/range-picker';
import { StarRating } from '@/components/star-rating';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { readPeriod } from '@/web/panel/period';
import { first, type SearchParams } from '@/web/panel/table-query';
import { isReadOnly, scopeOf, sectionHref, type AllyPanelViewer } from './viewer';

const PER_PAGE = 10;

/** Comparación con el promedio de aliados del mismo tipo: «+5 pts», «12 min más rápido»… */
function versus(value: number | null, benchmark: number | null): number | null {
  return value === null || benchmark === null || benchmark === 0
    ? null
    : (value - benchmark) / benchmark;
}

/** Parámetros de la URL como texto plano (para conservar el periodo al paginar). */
function flat(query: SearchParams): Record<string, string> {
  return Object.fromEntries(
    Object.entries(query).flatMap(([key, value]) => {
      const v = first(value);
      return v === undefined || key === 'page' ? [] : [[key, v]];
    }),
  );
}

/**
 * Reseñas y desempeño (A-08): calificación con su distribución, aceptación y tiempo de respuesta comparados con
 * aliados del mismo tipo, motivos de rechazo y todas las reseñas (también las que el equipo ocultó). La vista del
 * administrador (solo lectura) no lleva el enlace a editar el perfil.
 */
export async function AllyReviewsView({
  locale,
  viewer,
  query,
}: {
  locale: Locale;
  viewer: AllyPanelViewer;
  query: SearchParams;
}) {
  const readOnly = isReadOnly(viewer);
  const t = await getTranslations('panel.allyReviews');
  const rejection = await getTranslations('panel.rejection.reasons');
  const { panels, clock } = await getContainer();
  const period = readPeriod(query, clock.now(), 90);
  const page = Math.max(1, Number(first(query['page'])) || 1);
  const scope = scopeOf(viewer);
  const reviewsHref = sectionHref(viewer, 'reviews');

  const header = (
    <PageHeader
      title={t('title')}
      description={t('description')}
      actions={
        <RangePicker today={period.today} from={period.from} to={period.to} label={t('period')} />
      }
    />
  );

  const [stats, reviews] = await Promise.all([
    panels.allyStats({ from: period.from, to: period.to }, scope),
    panels.allyReviews({ page, perPage: PER_PAGE }, scope),
  ]);
  // La API responde 404 si la cuenta ya no tiene perfil de aliado (o el aliado no existe).
  if (!stats || !reviews) notFound();
  const pages = Math.max(1, Math.ceil(reviews.total / PER_PAGE));
  const acceptanceVs = versus(stats.acceptanceRate, stats.benchmark.acceptanceRate);
  const responseVs = versus(stats.avgResponseMinutes, stats.benchmark.avgResponseMinutes);
  const ratingVs = versus(stats.rating.average, stats.benchmark.averageRating);
  const vsLabel = (change: number | null) =>
    change === null ? undefined : t('vsPeers', { change: percent(change, locale) });

  return (
    <>
      {header}

      <section aria-labelledby="performance-title" className="mb-10">
        <h2 id="performance-title" className="sr-only">
          {t('performance')}
        </h2>
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <KpiCard
            emphasis
            label={t('kpi.rating')}
            value={
              stats.rating.average === null ? '—' : `${decimal(stats.rating.average, locale, 2)} ★`
            }
            icon={Star}
            change={ratingVs}
            changeLabel={vsLabel(ratingVs)}
            hint={t('kpi.ratingHint', { count: stats.rating.count })}
          />
          <KpiCard
            label={t('kpi.acceptance')}
            value={percent(stats.acceptanceRate, locale)}
            icon={Gauge}
            change={acceptanceVs}
            changeLabel={vsLabel(acceptanceVs)}
            hint={t('kpi.acceptanceHint', { accepted: stats.accepted, requests: stats.requests })}
          />
          <KpiCard
            label={t('kpi.response')}
            value={duration(stats.avgResponseMinutes, locale)}
            icon={Clock}
            goodWhen="down"
            change={responseVs}
            changeLabel={vsLabel(responseVs)}
            hint={t('kpi.responseHint')}
          />
          <KpiCard
            label={t('kpi.earnings')}
            value={money(stats.earnings, locale)}
            icon={Wallet}
            href={sectionHref(viewer, 'earnings')}
            hint={t('kpi.completed', { count: stats.completed })}
          />
        </div>

        <div className="mt-6 grid gap-6 lg:grid-cols-3">
          <Card>
            <CardHeader>
              <div>
                <CardTitle>{t('distribution')}</CardTitle>
                <CardDescription>{t('distributionHint')}</CardDescription>
              </div>
            </CardHeader>
            <CardContent>
              <BarList
                label={t('distribution')}
                items={(['5', '4', '3', '2', '1'] as const).map((stars) => ({
                  key: stars,
                  label: t('stars', { count: Number(stars) }),
                  value: reviews.summary.distribution[stars],
                  display: integer(reviews.summary.distribution[stars], locale),
                }))}
              />
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <div>
                <CardTitle>{t('funnel')}</CardTitle>
                <CardDescription>{t('funnelHint')}</CardDescription>
              </div>
            </CardHeader>
            <CardContent>
              <dl className="grid grid-cols-2 gap-3">
                {(
                  [
                    ['requests', stats.requests],
                    ['accepted', stats.accepted],
                    ['rejected', stats.rejected],
                    ['expired', stats.expired],
                    ['completed', stats.completed],
                    ['cancelledByAlly', stats.cancelledByAlly],
                  ] as const
                ).map(([key, value]) => (
                  <div key={key} className="rounded-xl bg-cream px-3 py-2.5">
                    <dt className="text-xs text-stone">{t(`counts.${key}`)}</dt>
                    <dd className="mt-0.5 text-xl font-semibold text-ink tabular-nums">{value}</dd>
                  </div>
                ))}
              </dl>
            </CardContent>
          </Card>
          <Card>
            <CardHeader>
              <div>
                <CardTitle>{t('rejections')}</CardTitle>
                <CardDescription>{t('rejectionsHint')}</CardDescription>
              </div>
            </CardHeader>
            <CardContent>
              <BarList
                label={t('rejections')}
                tone="dark"
                emptyLabel={t('noRejections')}
                items={stats.rejectionReasons.map((row) => {
                  const code = REJECTION_REASONS.find((r) => r === row.reason) ?? 'other';
                  return {
                    key: row.reason,
                    label: rejection(code),
                    value: row.count,
                    display: integer(row.count, locale),
                  };
                })}
              />
            </CardContent>
          </Card>
        </div>
      </section>

      <section aria-labelledby="reviews-title">
        <SectionTitle
          id="reviews-title"
          title={t('reviews')}
          description={t('reviewsHint', { count: reviews.total })}
        />
        {reviews.items.length === 0 ? (
          <EmptyState
            icon={MessageSquareQuote}
            title={t('empty')}
            description={t('emptyHint')}
            action={
              readOnly ? undefined : (
                <Button asChild variant="secondary">
                  <Link href="/ally/profile">{t('improveProfile')}</Link>
                </Button>
              )
            }
          />
        ) : (
          <>
            <ul className="grid gap-4 lg:grid-cols-2">
              {reviews.items.map((review) => (
                <li key={review.id}>
                  <Card className={review.visible ? 'h-full' : 'h-full opacity-70'}>
                    <CardContent className="space-y-3">
                      <div className="flex flex-wrap items-center justify-between gap-2">
                        <StarRating value={review.rating} label={`${review.rating}/5`} />
                        <span className="text-xs text-stone">
                          {dateOnly(review.createdAt, locale)}
                        </span>
                      </div>
                      <blockquote className="text-[0.9375rem] leading-relaxed text-ink">
                        {review.comment ? (
                          `“${review.comment}”`
                        ) : (
                          <span className="text-stone">{t('noComment')}</span>
                        )}
                      </blockquote>
                      <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                        <span className="font-medium text-ink">{review.reviewerName}</span>
                        <span className="flex items-center gap-2">
                          {!review.visible && <Badge>{t('hidden')}</Badge>}
                          <span className="inline-flex items-center gap-1 text-xs text-stone">
                            <CheckCircle2 className="size-3.5 text-success" aria-hidden="true" />
                            {t('verified', { folio: review.folio })}
                          </span>
                        </span>
                      </div>
                    </CardContent>
                  </Card>
                </li>
              ))}
            </ul>
            {pages > 1 && (
              <nav
                aria-label={t('pagination')}
                className="mt-6 flex items-center justify-center gap-3 text-sm"
              >
                {page > 1 && (
                  <Button asChild variant="secondary" size="sm">
                    <Link
                      href={{
                        pathname: reviewsHref,
                        query: { ...flat(query), page: page - 1 },
                      }}
                    >
                      {t('previous')}
                    </Link>
                  </Button>
                )}
                <span className="text-stone">{t('pageOf', { page, pages })}</span>
                {page < pages && (
                  <Button asChild variant="secondary" size="sm">
                    <Link
                      href={{
                        pathname: reviewsHref,
                        query: { ...flat(query), page: page + 1 },
                      }}
                    >
                      {t('next')}
                    </Link>
                  </Button>
                )}
              </nav>
            )}
          </>
        )}
      </section>
    </>
  );
}
