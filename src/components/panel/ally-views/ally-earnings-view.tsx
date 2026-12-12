import { CalendarClock, Download, HandCoins, Landmark, Receipt, Wallet } from 'lucide-react';
import { notFound } from 'next/navigation';
import { getTranslations } from 'next-intl/server';
import type { PayoutStatus } from '@/application/read-models/panels';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { EmptyState } from '@/components/panel/empty-state';
import { dateOnly, money, percent } from '@/components/panel/format';
import { KpiCard } from '@/components/panel/kpi-card';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { PayoutHoldNotice } from '@/components/panel/payout-hold-notice';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/field';
import { pickLocalized, type AllyId, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { localDate, type SearchParams } from '@/web/panel/table-query';
import { bookingHref, isReadOnly, scopeOf, sectionHref, type AllyPanelViewer } from './viewer';

const PAYOUT_TONES: Readonly<Record<PayoutStatus, BadgeTone>> = {
  scheduled: 'info',
  waiting: 'warning',
  in_review: 'danger',
  due: 'gold',
  paid: 'success',
};

/**
 * Ganancias (A-03): estado de cuenta por reserva (total, comisión, neto, estado del pago y fecha estimada = fin del
 * servicio + plazo de liquidación), cargos pendientes por cancelaciones, pagos recibidos y descarga en CSV.
 *
 * La vista del administrador (solo lectura) muestra lo mismo y descarga el CSV de ese aliado (`?allyId=`, que el proxy de
 * descargas solo acepta del administrador); el filtro de periodo es una consulta, no una acción.
 */
export async function AllyEarningsView({
  locale,
  viewer,
  query,
  published,
}: {
  locale: Locale;
  viewer: AllyPanelViewer;
  query: SearchParams;
  /** Si el perfil está publicado (solo cambia el texto del estado vacío para el propio aliado). */
  published: boolean;
}) {
  const readOnly = isReadOnly(viewer);
  const t = await getTranslations('panel.earnings');
  const { panels, rules } = await getContainer();
  const range = { from: localDate(query['from']), to: localDate(query['to']) };
  const exportQuery = new URLSearchParams(
    [
      ...Object.entries(range),
      ['allyId', viewer.kind === 'admin' ? viewer.allyId : undefined] as const,
    ].filter((e): e is [string, string] => Boolean(e[1])),
  ).toString();

  const header = (
    <PageHeader
      title={t('title')}
      description={t('description', {
        rate: percent(rules.commissionBps / 10_000, locale),
        hours: rules.payoutDelayHours,
      })}
      actions={
        <Button asChild variant="secondary">
          <a href={`/api/panel/export/earnings${exportQuery ? `?${exportQuery}` : ''}`} download>
            <Download aria-hidden="true" />
            {t('export')}
          </a>
        </Button>
      }
    />
  );

  const earnings = await panels.allyEarnings(range, scopeOf(viewer));
  // La API responde 404 si la cuenta ya no tiene perfil de aliado (o el aliado no existe).
  if (!earnings) notFound();
  const s = earnings.summary;

  const columns: DataTableColumn[] = [
    { id: 'folio', header: t('columns.folio'), hideable: false },
    { id: 'date', header: t('columns.date') },
    { id: 'package', header: t('columns.package') },
    { id: 'total', header: t('columns.total'), align: 'end' },
    { id: 'commission', header: t('columns.commission'), align: 'end' },
    { id: 'net', header: t('columns.net'), align: 'end' },
    { id: 'status', header: t('columns.status') },
    { id: 'payout', header: t('columns.payout') },
  ];

  return (
    <>
      {header}
      <PayoutHoldNotice
        locale={locale}
        allyId={viewer.kind === 'admin' ? (viewer.allyId as AllyId) : undefined}
      />

      <div className="mb-8 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard
          emphasis
          label={t('kpi.pending')}
          value={money(s.pending, locale)}
          icon={Wallet}
          hint={
            s.nextPayoutAt
              ? t('kpi.next', { date: dateOnly(s.nextPayoutAt, locale) })
              : t('kpi.noNext')
          }
        />
        <KpiCard
          label={t('kpi.paid')}
          value={money(s.paid, locale)}
          icon={Landmark}
          hint={t('kpi.paidHint', { count: earnings.payouts.length })}
        />
        <KpiCard
          label={t('kpi.net')}
          value={money(s.allyPayout, locale)}
          icon={HandCoins}
          hint={t('kpi.netHint', { gross: money(s.gross, locale) })}
        />
        <KpiCard
          label={t('kpi.charges')}
          value={money(s.pendingCharges, locale)}
          icon={Receipt}
          hint={t('kpi.chargesHint')}
        />
      </div>

      <Card className="mb-8">
        <CardContent className="flex flex-wrap items-end justify-between gap-4">
          <div className="max-w-xl">
            <p className="text-sm font-semibold text-ink">{t('split.title')}</p>
            <p className="mt-1 text-sm leading-relaxed text-stone">
              {t('split.body', {
                total: money(s.gross, locale),
                commission: money(s.commission, locale),
                net: money(s.allyPayout, locale),
              })}
            </p>
          </div>
          <form method="get" className="flex flex-wrap items-end gap-2">
            <label>
              <span className="mb-1 block text-xs text-stone">{t('from')}</span>
              <Input
                type="date"
                name="from"
                defaultValue={range.from}
                className="h-9 w-40 text-sm"
              />
            </label>
            <label>
              <span className="mb-1 block text-xs text-stone">{t('to')}</span>
              <Input type="date" name="to" defaultValue={range.to} className="h-9 w-40 text-sm" />
            </label>
            <Button type="submit" size="sm" variant="dark">
              {t('filter')}
            </Button>
            {(range.from || range.to) && (
              <Button asChild size="sm" variant="ghost">
                <Link href={sectionHref(viewer, 'earnings')}>{t('clear')}</Link>
              </Button>
            )}
          </form>
        </CardContent>
      </Card>

      <section aria-labelledby="statement-title" className="mb-10">
        <SectionTitle
          id="statement-title"
          title={t('statement')}
          description={t('statementHint')}
        />
        <DataTable
          caption={t('statement')}
          columns={columns}
          total={earnings.items.length}
          page={1}
          perPage={Math.max(1, earnings.items.length)}
          paginated={false}
          empty={
            <EmptyState
              compact
              icon={Wallet}
              title={t('empty')}
              description={readOnly ? undefined : published ? t('emptyPublished') : t('emptyHint')}
            />
          }
          rows={earnings.items.map((item) => ({
            id: item.bookingId,
            tone: item.payoutStatus === 'in_review' ? ('danger' as const) : undefined,
            cells: {
              folio: (
                <Link
                  href={bookingHref(viewer, item.folio)}
                  className="font-semibold whitespace-nowrap text-brand-700 hover:underline"
                >
                  {item.folio}
                </Link>
              ),
              date: <span className="whitespace-nowrap">{dateOnly(item.startsAt, locale)}</span>,
              package: (
                <span className="block max-w-52 truncate">
                  {pickLocalized(item.packageName, locale)}
                  <span className="text-xs text-stone"> · {item.guests}</span>
                </span>
              ),
              total: money(item.total, locale),
              commission: <span className="text-stone">−{money(item.commission, locale)}</span>,
              net: <span className="font-semibold">{money(item.allyPayout, locale)}</span>,
              status: (
                <Badge tone={PAYOUT_TONES[item.payoutStatus]} dot>
                  {t(`payoutStatus.${item.payoutStatus}`)}
                </Badge>
              ),
              payout: item.paidAt ? (
                <span className="whitespace-nowrap text-success">
                  {dateOnly(item.paidAt, locale)}
                </span>
              ) : item.estimatedPayoutAt ? (
                <span className="inline-flex items-center gap-1 whitespace-nowrap text-stone">
                  <CalendarClock className="size-3.5" aria-hidden="true" />
                  {t('estimated', { date: dateOnly(item.estimatedPayoutAt, locale) })}
                </span>
              ) : (
                '—'
              ),
            },
          }))}
        />
      </section>

      <div className="grid gap-6 lg:grid-cols-2">
        <section aria-labelledby="payouts-title">
          <SectionTitle id="payouts-title" title={t('payouts')} />
          {earnings.payouts.length === 0 ? (
            <EmptyState compact icon={Landmark} title={t('noPayouts')} />
          ) : (
            <Card>
              <ul>
                {earnings.payouts.map((payout) => (
                  <li
                    key={payout.id}
                    className="flex flex-wrap items-center gap-3 border-b border-line/70 px-5 py-3.5 last:border-b-0"
                  >
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-semibold text-ink">
                        {dateOnly(payout.paidAt, locale)}
                      </p>
                      <p className="truncate text-xs text-stone">
                        {t('reference', { reference: payout.transferReference })} ·{' '}
                        {payout.folios.join(', ')}
                      </p>
                    </div>
                    <span className="font-semibold text-ink tabular-nums">
                      {money(payout.amount, locale)}
                    </span>
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </section>
        <section aria-labelledby="charges-title">
          <SectionTitle id="charges-title" title={t('charges')} description={t('chargesHint')} />
          {earnings.charges.length === 0 ? (
            <EmptyState compact icon={Receipt} title={t('noCharges')} />
          ) : (
            <Card>
              <ul>
                {earnings.charges.map((charge) => (
                  <li
                    key={charge.refundId}
                    className="flex flex-wrap items-center gap-3 border-b border-line/70 px-5 py-3.5 last:border-b-0"
                  >
                    <div className="min-w-0 flex-1">
                      <p className="text-sm font-semibold text-ink">{charge.folio}</p>
                      <p className="text-xs text-stone">{dateOnly(charge.createdAt, locale)}</p>
                    </div>
                    <Badge tone={charge.settled ? 'success' : 'warning'}>
                      {charge.settled ? t('chargeSettled') : t('chargePending')}
                    </Badge>
                    <span className="font-semibold text-ink tabular-nums">
                      −{money(charge.amount, locale)}
                    </span>
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </section>
      </div>
    </>
  );
}
