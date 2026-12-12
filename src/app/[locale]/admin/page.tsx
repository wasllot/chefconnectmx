import {
  AlertTriangle,
  Banknote,
  CalendarCheck,
  Clock,
  Gauge,
  HandCoins,
  ShieldAlert,
  Star,
  Users,
  XCircle,
} from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import {
  GRANULARITIES,
  MONEY_METRICS,
  TIMESERIES_METRICS,
  type Kpis,
} from '@/application/read-models/panels';
import { BarList, Funnel } from '@/components/panel/charts/bar-list';
import { MetricSwitcher } from '@/components/panel/charts/metric-switcher';
import { TrendChart } from '@/components/panel/charts/trend-chart';
import {
  decimal,
  delta,
  duration,
  integer,
  money,
  percent,
  shortLocalDate,
} from '@/components/panel/format';
import { KpiCard } from '@/components/panel/kpi-card';
import { PageHeader } from '@/components/panel/page-header';
import { RangePicker } from '@/components/panel/range-picker';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { readPeriod } from '@/web/panel/period';
import { first, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const generateMetadata = panelMetadata('panel.nav.overview', { area: 'admin' });

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

/** Resumen de administración: pendientes, KPIs del periodo con su variación, tendencia, embudo y cortes. */
export default async function AdminOverviewPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin', ['admin']);
  const query = await searchParams;

  const t = await getTranslations('panel.overview');
  const types = await getTranslations('allyTypes');
  const { admin, panels, clock, rules } = await getContainer();
  const now = clock.now();
  const period = readPeriod(query, now, 30);
  const metric = TIMESERIES_METRICS.find((m) => m === first(query['metric'])) ?? 'requests';
  const granularity = GRANULARITIES.find((g) => g === first(query['granularity'])) ?? 'day';

  const [counts, overview, series] = await Promise.all([
    admin.counts(now, rules.payoutDelayHours),
    panels.overview({ from: period.from, to: period.to }),
    panels.timeseries(metric, { from: period.from, to: period.to, granularity }),
  ]);

  const attention = [
    {
      key: 'pendingApplications',
      count: counts.pendingApplications,
      href: '/admin/allies/applications',
      icon: Users,
    },
    { key: 'openClaims', count: counts.openClaims, href: '/admin/claims', icon: ShieldAlert },
    { key: 'anomalies', count: counts.paymentAnomalies, href: '/admin/money', icon: AlertTriangle },
    { key: 'pendingRefunds', count: counts.pendingRefunds, href: '/admin/money', icon: HandCoins },
    { key: 'duePayouts', count: counts.duePayoutBookings, href: '/admin/payouts', icon: Banknote },
  ] as const;

  const change = (pick: (k: Kpis) => number) => {
    const value = delta(pick(overview.current), pick(overview.previous));
    return {
      change: value,
      changeLabel: value === null ? undefined : t('vsPrevious', { change: percent(value, locale) }),
    };
  };

  return (
    <>
      <PageHeader
        eyebrow={t('eyebrow', { date: shortLocalDate(period.today, locale, true) })}
        title={t('title')}
        description={t('description')}
        actions={
          <RangePicker today={period.today} from={period.from} to={period.to} label={t('period')} />
        }
      />

      <section aria-labelledby="attention-title" className="mb-8">
        <h2 id="attention-title" className="sr-only">
          {t('attention')}
        </h2>
        <ul className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-5">
          {attention.map(({ key, count, href, icon: Icon }) => (
            <li key={key}>
              <Link
                href={href}
                className="group flex h-full items-center gap-3 rounded-xl border border-line bg-white px-4 py-3 transition-colors hover:border-brand-300"
              >
                <span
                  aria-hidden="true"
                  className={
                    count > 0
                      ? 'flex size-9 shrink-0 items-center justify-center rounded-lg bg-night text-brand-300'
                      : 'flex size-9 shrink-0 items-center justify-center rounded-lg bg-bone text-stone'
                  }
                >
                  <Icon className="size-4" />
                </span>
                <span className="min-w-0">
                  <span className="block text-xl leading-none font-semibold text-ink tabular-nums">
                    {count}
                  </span>
                  <span className="mt-1 block text-xs leading-snug text-stone group-hover:text-ink">
                    {t(`counts.${key}`)}
                  </span>
                </span>
              </Link>
            </li>
          ))}
        </ul>
      </section>

      <section aria-labelledby="kpi-title">
        <h2 id="kpi-title" className="sr-only">
          {t('kpis')}
        </h2>
        <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
          <KpiCard
            emphasis
            label={t('kpi.gmv')}
            value={money(overview.current.gmv, locale)}
            icon={Banknote}
            hint={t('kpi.gmvHint')}
            {...change((k) => k.gmv.cents)}
          />
          <KpiCard
            label={t('kpi.commission')}
            value={money(overview.current.commission, locale)}
            icon={HandCoins}
            hint={t('kpi.commissionHint', {
              rate: percent(rules.commissionBps / 10_000, locale),
            })}
            {...change((k) => k.commission.cents)}
          />
          <KpiCard
            label={t('kpi.requests')}
            value={integer(overview.current.requests, locale)}
            icon={CalendarCheck}
            href="/admin/bookings"
            hint={t('kpi.paidOf', { paid: integer(overview.current.paid, locale) })}
            {...change((k) => k.requests)}
          />
          <KpiCard
            label={t('kpi.acceptance')}
            value={percent(overview.current.acceptanceRate, locale)}
            icon={Gauge}
            hint={t('kpi.expired', { count: overview.current.expired })}
            {...change((k) => k.acceptanceRate ?? 0)}
          />
          <KpiCard
            label={t('kpi.response')}
            value={duration(overview.current.avgResponseMinutes, locale)}
            icon={Clock}
            goodWhen="down"
            hint={t('kpi.responseHint')}
            {...change((k) => k.avgResponseMinutes ?? 0)}
          />
          <KpiCard
            label={t('kpi.cancellations')}
            value={integer(overview.current.cancelled, locale)}
            icon={XCircle}
            goodWhen="down"
            hint={t('kpi.refunds', {
              count: overview.current.refundsCount,
              amount: money(overview.current.refundsAmount, locale),
            })}
            {...change((k) => k.cancelled)}
          />
          <KpiCard
            label={t('kpi.claims')}
            value={decimal(overview.current.claimsPer100, locale)}
            icon={ShieldAlert}
            goodWhen="down"
            href="/admin/claims"
            hint={t('kpi.claimsHint', { count: overview.current.claims })}
            {...change((k) => k.claimsPer100 ?? 0)}
          />
          <KpiCard
            label={t('kpi.rating')}
            value={
              overview.current.averageRating === null
                ? '—'
                : `${decimal(overview.current.averageRating, locale, 2)} ★`
            }
            icon={Star}
            href="/admin/reviews"
            hint={t('kpi.reviews', { count: overview.current.reviews })}
            {...change((k) => k.averageRating ?? 0)}
          />
        </div>
      </section>

      <div className="mt-6 grid gap-6 xl:grid-cols-3">
        <Card className="xl:col-span-2">
          <CardHeader>
            <div>
              <CardTitle>{t(`metrics.${metric}`)}</CardTitle>
              <CardDescription>
                {t('trendDescription', {
                  from: shortLocalDate(period.from, locale),
                  to: shortLocalDate(period.to, locale),
                })}
              </CardDescription>
            </div>
            <MetricSwitcher />
          </CardHeader>
          <CardContent>
            <TrendChart
              points={series.points}
              kind={MONEY_METRICS.includes(metric) ? 'money' : 'count'}
              granularity={series.granularity}
              label={t(`metrics.${metric}`)}
            />
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('funnel.title')}</CardTitle>
              <CardDescription>{t('funnel.description')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent>
            <Funnel
              label={t('funnel.title')}
              stages={(['requests', 'accepted', 'paid', 'completed'] as const).map(
                (stage, index, all) => {
                  const value = overview.current[stage];
                  const before = index > 0 ? overview.current[all[index - 1]!] : value;
                  return {
                    key: stage,
                    label: t(`funnel.${stage}`),
                    value,
                    display: integer(value, locale),
                    conversion:
                      before > 0
                        ? t('funnel.conversion', { rate: percent(value / before, locale) })
                        : undefined,
                  };
                },
              )}
            />
          </CardContent>
        </Card>
      </div>

      <div className="mt-6 grid gap-6 lg:grid-cols-3">
        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('byZone')}</CardTitle>
              <CardDescription>{t('byDescription')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent>
            <BarList
              label={t('byZone')}
              emptyLabel={t('noData')}
              items={overview.byZone.map((zone) => ({
                key: zone.zoneId,
                label: zone.zoneName,
                value: zone.requests,
                display: integer(zone.requests, locale),
                secondary: t('paidGmv', {
                  paid: zone.paid,
                  gmv: money(zone.gmv, locale),
                }),
              }))}
            />
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('byType')}</CardTitle>
              <CardDescription>{t('byDescription')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent>
            <BarList
              label={t('byType')}
              emptyLabel={t('noData')}
              tone="dark"
              items={overview.byAllyType.map((row) => ({
                key: row.type,
                label: types(`${row.type}Plural`),
                value: row.requests,
                display: integer(row.requests, locale),
                secondary: t('paidGmv', { paid: row.paid, gmv: money(row.gmv, locale) }),
              }))}
            />
          </CardContent>
        </Card>
        <Card>
          <CardHeader>
            <div>
              <CardTitle>{t('supply.title')}</CardTitle>
              <CardDescription>{t('supply.description')}</CardDescription>
            </div>
          </CardHeader>
          <CardContent className="space-y-5">
            <dl className="grid grid-cols-3 gap-3 text-center">
              {(
                [
                  ['approved', overview.supply.approvedAllies],
                  ['published', overview.supply.publishedAllies],
                  ['pending', overview.supply.pendingApplications],
                ] as const
              ).map(([key, value]) => (
                <div key={key} className="rounded-xl bg-cream px-2 py-3">
                  <dt className="text-xs text-stone">{t(`supply.${key}`)}</dt>
                  <dd className="mt-1 text-2xl font-semibold text-ink tabular-nums">{value}</dd>
                </div>
              ))}
            </dl>
            <div>
              <div className="mb-1.5 flex justify-between text-xs text-stone">
                <span>{t('supply.publishedShare')}</span>
                <span className="font-semibold text-ink">
                  {percent(
                    overview.supply.approvedAllies === 0
                      ? null
                      : overview.supply.publishedAllies / overview.supply.approvedAllies,
                    locale,
                  )}
                </span>
              </div>
              <div className="h-2 overflow-hidden rounded-full bg-bone" aria-hidden="true">
                <div
                  className="h-full rounded-full bg-brand-700"
                  style={{
                    width: `${
                      overview.supply.approvedAllies === 0
                        ? 0
                        : (overview.supply.publishedAllies / overview.supply.approvedAllies) * 100
                    }%`,
                  }}
                />
              </div>
            </div>
            <Link
              href="/admin/allies"
              className="inline-flex text-sm font-semibold text-brand-700 hover:underline"
            >
              {t('supply.link')} →
            </Link>
          </CardContent>
        </Card>
      </div>
    </>
  );
}
