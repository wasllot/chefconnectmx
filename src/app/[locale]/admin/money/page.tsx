import { AlertTriangle, HandCoins, Send } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, money } from '@/components/panel/format';
import { ActionDialog, SubmitButton } from '@/components/panel/forms/action-dialog';
import { MoneyTabs } from '@/components/panel/money-tabs';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { executeRefundAction, refundAnomalyAction } from '@/web/actions/admin';
import { refundReasonLabel } from '@/web/panel/labels';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.money');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const REFUND_STATUSES = ['pending', 'executed', 'failed'] as const;
const REFUND_TONES: Readonly<Record<(typeof REFUND_STATUSES)[number], BadgeTone>> = {
  pending: 'warning',
  executed: 'success',
  failed: 'danger',
};

const SPEC = {
  sorts: ['createdAt', 'amount', 'executedAt'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: { status: [...REFUND_STATUSES] },
} as const;

/**
 * Dinero · reembolsos: los pendientes de ejecutar en Mercado Pago, los pagos con anomalía (para crear el reembolso
 * total) y el historial completo de reembolsos con filtros y exportación.
 */
export default async function AdminMoneyPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/money', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.money');
  const legacy = await getTranslations('admin.money');
  const refundReason = await refundReasonLabel();
  const { admin, panels, clock, rules } = await getContainer();
  const [refunds, anomalies, counts, history] = await Promise.all([
    admin.listPendingRefunds(),
    admin.listPaymentAnomalies(),
    admin.counts(clock.now(), rules.payoutDelayHours),
    panels.table('refunds', query),
  ]);

  const columns: DataTableColumn[] = [
    { id: 'folio', header: t('columns.folio'), hideable: false },
    { id: 'createdAt', header: t('columns.createdAt'), sortKey: 'createdAt', firstDir: 'desc' },
    { id: 'diner', header: t('columns.diner') },
    { id: 'reason', header: t('columns.reason') },
    {
      id: 'amount',
      header: t('columns.amount'),
      sortKey: 'amount',
      firstDir: 'desc',
      align: 'end',
    },
    { id: 'charge', header: t('columns.allyCharge'), align: 'end' },
    { id: 'status', header: t('columns.status') },
    { id: 'executedAt', header: t('columns.executedAt'), sortKey: 'executedAt', firstDir: 'desc' },
  ];

  return (
    <>
      <PageHeader title={t('title')} description={t('description')}>
        <MoneyTabs refunds={refunds.length + anomalies.length} payouts={counts.duePayoutBookings} />
      </PageHeader>

      <div className="grid gap-6 xl:grid-cols-2">
        <section aria-labelledby="refunds-title">
          <SectionTitle
            id="refunds-title"
            title={legacy('refunds')}
            description={t('refundsHint')}
          />
          {refunds.length === 0 ? (
            <EmptyState compact icon={HandCoins} title={legacy('noRefunds')} />
          ) : (
            <Card>
              <ul>
                {refunds.map((refund) => (
                  <li
                    key={refund.id}
                    className="flex flex-wrap items-center gap-4 border-b border-line/70 px-5 py-4 last:border-b-0"
                  >
                    <div className="min-w-0 flex-1">
                      <Link
                        href={`/admin/bookings/${refund.folio}`}
                        className="font-semibold text-brand-700 hover:underline"
                      >
                        {refund.folio}
                      </Link>
                      <p className="truncate text-sm text-ink">
                        {refund.dinerName} · {refundReason(refund.reason)}
                      </p>
                      <p className="text-xs text-stone">{dateTime(refund.createdAt, locale)}</p>
                      {refund.allyCharge.isPositive() && (
                        <p className="mt-1 text-xs font-medium text-warning">
                          {legacy('charge', { amount: money(refund.allyCharge, locale) })}
                        </p>
                      )}
                    </div>
                    <p className="text-lg font-semibold text-ink tabular-nums">
                      {money(refund.amount, locale)}
                    </p>
                    <form action={executeRefundAction.bind(null, locale, refund.id)}>
                      <SubmitButton
                        label={legacy('execute')}
                        size="sm"
                        icon={<Send aria-hidden="true" />}
                      />
                    </form>
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </section>

        <section aria-labelledby="anomalies-title">
          <SectionTitle
            id="anomalies-title"
            title={legacy('anomalies')}
            description={t('anomaliesHint')}
          />
          {anomalies.length === 0 ? (
            <EmptyState compact icon={AlertTriangle} title={legacy('noAnomalies')} />
          ) : (
            <Card>
              <ul>
                {anomalies.map((anomaly) => (
                  <li
                    key={anomaly.paymentId}
                    className="flex flex-wrap items-center gap-4 border-b border-line/70 px-5 py-4 last:border-b-0"
                  >
                    <div className="min-w-0 flex-1">
                      <p className="flex flex-wrap items-center gap-2">
                        <Link
                          href={`/admin/bookings/${anomaly.folio}`}
                          className="font-semibold text-brand-700 hover:underline"
                        >
                          {anomaly.folio}
                        </Link>
                        <Badge tone="warning">{legacy(`anomaly.${anomaly.anomaly}`)}</Badge>
                      </p>
                      <p className="truncate text-sm text-stone">
                        {anomaly.dinerName} · {anomaly.providerPaymentId} ·{' '}
                        {dateTime(anomaly.createdAt, locale)}
                      </p>
                    </div>
                    <div className="text-right text-sm">
                      <p className="font-semibold text-ink">
                        {legacy('paid', { amount: money(anomaly.amount, locale) })}
                      </p>
                      <p className="text-stone">
                        {legacy('expected', { amount: money(anomaly.bookingTotal, locale) })}
                      </p>
                    </div>
                    <ActionDialog
                      triggerLabel={legacy('refundAll')}
                      title={legacy('refundAll')}
                      description={t('refundAnomalyDescription', {
                        amount: money(anomaly.amount, locale),
                        folio: anomaly.folio,
                      })}
                      action={refundAnomalyAction.bind(
                        null,
                        locale,
                        anomaly.bookingId,
                        anomaly.paymentId,
                        anomaly.amount.cents,
                      )}
                      fields={[
                        {
                          name: 'reason',
                          label: legacy('reason'),
                          required: true,
                          minLength: 3,
                          maxLength: 500,
                          defaultValue: legacy(`anomaly.${anomaly.anomaly}`),
                        },
                      ]}
                      submitLabel={legacy('refundAll')}
                    />
                  </li>
                ))}
              </ul>
            </Card>
          )}
        </section>
      </div>

      <section aria-labelledby="history-title" className="mt-10">
        <SectionTitle id="history-title" title={t('history')} description={t('historyHint')} />
        <DataTable
          caption={t('history')}
          columns={columns}
          total={history.total}
          page={query.page}
          perPage={query.perPage}
          sort={query.sort}
          dir={query.dir}
          rows={history.items.map((row) => ({
            id: row.id,
            tone: row.status === 'failed' ? ('danger' as const) : undefined,
            cells: {
              folio: (
                <Link
                  href={`/admin/bookings/${row.folio}`}
                  className="font-semibold whitespace-nowrap text-brand-700 hover:underline"
                >
                  {row.folio}
                </Link>
              ),
              createdAt: (
                <span className="whitespace-nowrap">{dateTime(row.createdAt, locale)}</span>
              ),
              diner: row.dinerName,
              reason: <span className="block max-w-64 truncate">{refundReason(row.reason)}</span>,
              amount: <span className="font-semibold">{money(row.amount, locale)}</span>,
              charge: row.allyCharge.isPositive() ? money(row.allyCharge, locale) : '—',
              status: (
                <Badge tone={REFUND_TONES[row.status]} dot>
                  {t(`refundStatus.${row.status}`)}
                </Badge>
              ),
              executedAt: row.executedAt ? (
                <span className="whitespace-nowrap text-stone">
                  {dateTime(row.executedAt, locale)}
                  {row.executedByName && (
                    <span className="block text-xs">{row.executedByName}</span>
                  )}
                </span>
              ) : (
                '—'
              ),
            },
          }))}
          toolbar={
            <TableToolbar
              searchLabel={t('searchRefunds')}
              dateRange
              exportHref="/api/panel/export/refunds"
              filters={[
                {
                  key: 'status',
                  label: t('columns.status'),
                  options: REFUND_STATUSES.map((s) => ({
                    value: s,
                    label: t(`refundStatus.${s}`),
                  })),
                },
              ]}
            />
          }
        />
      </section>
    </>
  );
}
