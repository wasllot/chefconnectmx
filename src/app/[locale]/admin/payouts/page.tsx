import { Ban, Banknote, Download, Landmark, ShieldAlert, ShieldCheck, Unlock } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { PayoutRisk } from '@/application/ports/money-risk';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { EmptyState } from '@/components/panel/empty-state';
import { dateOnly, dateTime, money } from '@/components/panel/format';
import { ActionDialog, SubmitButton } from '@/components/panel/forms/action-dialog';
import { MoneyTabs } from '@/components/panel/money-tabs';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { Input, Label } from '@/components/ui/field';
import { Money } from '@/domain/shared/money';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { registerPayoutAction } from '@/web/actions/admin';
import { releaseHoldAction } from '@/web/actions/money-risk';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.payouts', 'panel.nav.money']);

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const SPEC = {
  sorts: ['paidAt', 'amount'],
  defaultSort: 'paidAt',
  defaultDir: 'desc',
  filters: { allyId: 'uuid' },
} as const;

/** Insignia del estado de pagos de un aliado (M-06): retenido por cambio de CLABE o bloqueado hasta revisión. */
function RiskBadge({
  risk,
  locale,
  label,
}: {
  risk: PayoutRisk;
  locale: Locale;
  label: (reason: NonNullable<PayoutRisk['reason']>, date: string) => string;
}) {
  if (risk.status === 'clear' || !risk.reason) return null;
  const blocked = risk.status === 'blocked';
  const Icon = blocked ? Ban : ShieldAlert;
  return (
    <Badge tone={blocked ? 'danger' : 'warning'}>
      <Icon aria-hidden="true" />
      {label(risk.reason, risk.heldUntil ? dateTime(risk.heldUntil, locale) : '—')}
    </Badge>
  );
}

/**
 * Dinero · liquidaciones: lo que ya procede pagar a cada aliado (servicio terminado hace el plazo de liquidación y sin
 * reclamación abierta), con su CLABE y cargos pendientes; registrar la transferencia, y el historial de pagos. También el
 * antifraude de la CLABE (M-06): aliados retenidos por un cambio reciente o bloqueados hasta revisión, con su liberación.
 */
export default async function AdminPayoutsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/payouts', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.payouts');
  const legacy = await getTranslations('admin.payouts');
  const risk = await getTranslations('panel.payoutRisk');
  const { admin, panels, clock, rules, moneyRisk } = await getContainer();
  const [due, history, refunds, anomalies, holds] = await Promise.all([
    admin.listDuePayouts(clock.now(), rules.payoutDelayHours),
    panels.table('payouts', query),
    admin.listPendingRefunds(),
    admin.listPaymentAnomalies(),
    moneyRisk.payoutHolds(),
  ]);
  const riskByAlly = new Map(holds.map((hold) => [hold.allyId, hold]));
  const riskLabel = (reason: NonNullable<PayoutRisk['reason']>, date: string) =>
    risk(`badge.${reason}`, { date });

  const columns: DataTableColumn[] = [
    { id: 'paidAt', header: t('columns.paidAt'), sortKey: 'paidAt', firstDir: 'desc' },
    { id: 'ally', header: t('columns.ally'), hideable: false },
    { id: 'reference', header: t('columns.reference') },
    { id: 'folios', header: t('columns.folios') },
    { id: 'registeredBy', header: t('columns.registeredBy') },
    {
      id: 'amount',
      header: t('columns.amount'),
      sortKey: 'amount',
      firstDir: 'desc',
      align: 'end',
    },
  ];

  return (
    <>
      <PageHeader
        title={t('title')}
        description={t('description', { hours: rules.payoutDelayHours })}
        actions={
          <>
            <Button asChild variant="secondary" size="sm">
              <Link href="/admin/payouts/blocklist">
                <Ban aria-hidden="true" />
                {risk('blocklistLink')}
              </Link>
            </Button>
            <Button asChild variant="secondary" size="sm">
              <a href="/api/admin/payouts.csv?kind=due" download>
                <Download aria-hidden="true" />
                {legacy('csvDue')}
              </a>
            </Button>
            <Button asChild variant="secondary" size="sm">
              <a href="/api/admin/payouts.csv?kind=paid" download>
                <Download aria-hidden="true" />
                {legacy('csvPaid')}
              </a>
            </Button>
          </>
        }
      >
        <MoneyTabs
          refunds={refunds.length + anomalies.length}
          payouts={due.reduce((sum, group) => sum + group.bookings.length, 0)}
        />
      </PageHeader>

      <section aria-labelledby="due-title">
        <SectionTitle id="due-title" title={t('due')} description={t('dueHint')} />
        {due.length === 0 ? (
          <EmptyState compact icon={Banknote} title={legacy('none')} description={t('noneHint')} />
        ) : (
          <ul className="grid gap-5 xl:grid-cols-2">
            {due.map((group) => {
              const net = group.gross.subtract(group.pendingCharges).max(Money.ZERO);
              const allyRisk = riskByAlly.get(group.allyId);
              return (
                <li key={group.allyId}>
                  <Card className="h-full">
                    <form action={registerPayoutAction.bind(null, locale, group.allyId)}>
                      <CardHeader>
                        <div className="min-w-0">
                          <h3 className="truncate text-lg font-semibold text-ink">
                            {group.allyName}
                          </h3>
                          {group.clabe ? (
                            <p className="mt-1 inline-flex items-center gap-1.5 font-mono text-xs text-stone">
                              <Landmark className="size-3.5" aria-hidden="true" />
                              {group.clabe}
                            </p>
                          ) : (
                            <Badge tone="danger" className="mt-1">
                              {legacy('missingClabe')}
                            </Badge>
                          )}
                          {allyRisk && allyRisk.status !== 'clear' && (
                            <div className="mt-2 space-y-1">
                              <RiskBadge risk={allyRisk} locale={locale} label={riskLabel} />
                              <p className="text-xs text-stone">{risk('cardHint')}</p>
                            </div>
                          )}
                        </div>
                        <div className="text-right">
                          <p className="text-xs text-stone">{t('net')}</p>
                          <p className="text-2xl font-semibold text-ink tabular-nums">
                            {money(net, locale)}
                          </p>
                          <p className="text-xs text-stone">
                            {legacy('gross', { amount: money(group.gross, locale) })}
                            {group.pendingCharges.isPositive() &&
                              ` · ${legacy('charges', { amount: money(group.pendingCharges, locale) })}`}
                          </p>
                        </div>
                      </CardHeader>
                      <CardContent>
                        <fieldset>
                          <legend className="mb-2 text-sm font-medium text-ink">
                            {t('bookings')}
                          </legend>
                          <ul className="divide-y divide-line/70 rounded-xl border border-line">
                            {group.bookings.map((booking) => (
                              <li key={booking.bookingId}>
                                <label className="flex min-h-11 cursor-pointer items-center gap-3 px-3 text-sm hover:bg-cream/60">
                                  <input
                                    type="checkbox"
                                    name="booking"
                                    value={booking.bookingId}
                                    defaultChecked
                                    className="size-4 accent-brand-700"
                                  />
                                  <span className="font-medium text-ink">{booking.folio}</span>
                                  <span className="text-stone">
                                    {t('ended', { date: dateOnly(booking.endedAt, locale) })}
                                  </span>
                                  <span className="ml-auto font-semibold text-ink tabular-nums">
                                    {money(booking.allyPayout, locale)}
                                  </span>
                                </label>
                              </li>
                            ))}
                          </ul>
                        </fieldset>
                      </CardContent>
                      <CardFooter className="items-end">
                        <div className="min-w-56 flex-1">
                          <Label htmlFor={`ref-${group.allyId}`}>{legacy('reference')}</Label>
                          <Input
                            id={`ref-${group.allyId}`}
                            name="reference"
                            required
                            minLength={3}
                            maxLength={120}
                            autoComplete="off"
                          />
                        </div>
                        <SubmitButton label={legacy('register')} />
                      </CardFooter>
                    </form>
                  </Card>
                </li>
              );
            })}
          </ul>
        )}
      </section>

      <section aria-labelledby="holds-title" className="mt-10">
        <SectionTitle id="holds-title" title={risk('section')} description={risk('sectionHint')} />
        {holds.length === 0 ? (
          <EmptyState
            compact
            icon={ShieldCheck}
            title={risk('none')}
            description={risk('noneHint')}
          />
        ) : (
          <Card>
            <ul>
              {holds.map((hold) => (
                <li
                  key={hold.allyId}
                  className="flex flex-wrap items-center gap-x-4 gap-y-2 border-b border-line/70 px-5 py-4 last:border-b-0 sm:px-6"
                >
                  <div className="min-w-0 flex-1">
                    <p className="flex flex-wrap items-center gap-2">
                      <span className="font-semibold text-ink">{hold.allyName}</span>
                      <RiskBadge risk={hold} locale={locale} label={riskLabel} />
                    </p>
                    <p className="mt-1 flex flex-wrap gap-x-3 gap-y-0.5 text-xs text-stone">
                      <span className="inline-flex items-center gap-1 font-mono">
                        <Landmark className="size-3.5" aria-hidden="true" />
                        {hold.clabeLast4
                          ? risk('clabe', { last4: hold.clabeLast4 })
                          : risk('noClabe')}
                      </span>
                      <span>{risk('changes', { count: hold.changesInWindow })}</span>
                      {hold.lastChangeAt && (
                        <span>
                          {risk('lastChange', { date: dateTime(hold.lastChangeAt, locale) })}
                        </span>
                      )}
                    </p>
                    {hold.reason === 'blocklist' && (
                      <p className="mt-1 text-xs text-stone">{risk('blocklistHint')}</p>
                    )}
                  </div>
                  {hold.holdId ? (
                    <ActionDialog
                      triggerLabel={risk('release')}
                      triggerIcon={<Unlock aria-hidden="true" />}
                      title={risk('releaseTitle', { name: hold.allyName })}
                      description={risk('releaseDescription')}
                      action={releaseHoldAction.bind(null, locale, hold.holdId)}
                      fields={[
                        {
                          name: 'note',
                          label: risk('releaseNote'),
                          type: 'textarea',
                          required: true,
                          minLength: 3,
                          maxLength: 1000,
                        },
                      ]}
                      submitLabel={risk('releaseSubmit')}
                    />
                  ) : (
                    <Button asChild variant="secondary" size="sm">
                      <Link href="/admin/payouts/blocklist">{risk('blocklistLink')}</Link>
                    </Button>
                  )}
                </li>
              ))}
            </ul>
          </Card>
        )}
      </section>

      <section aria-labelledby="history-title" className="mt-10">
        <SectionTitle id="history-title" title={legacy('history')} />
        <DataTable
          caption={legacy('history')}
          columns={columns}
          total={history.total}
          page={query.page}
          perPage={query.perPage}
          sort={query.sort}
          dir={query.dir}
          rows={history.items.map((row) => ({
            id: row.id,
            cells: {
              paidAt: <span className="whitespace-nowrap">{dateTime(row.paidAt, locale)}</span>,
              ally: <span className="font-medium text-ink">{row.allyName}</span>,
              reference: <span className="font-mono text-xs">{row.transferReference}</span>,
              folios: (
                <span className="flex max-w-72 flex-wrap gap-1">
                  {row.folios.map((folio) => (
                    <Link
                      key={folio}
                      href={`/admin/bookings/${folio}`}
                      className="rounded bg-cream px-1.5 py-0.5 text-xs font-medium text-brand-700 hover:underline"
                    >
                      {folio}
                    </Link>
                  ))}
                </span>
              ),
              registeredBy: row.registeredByName ?? '—',
              amount: <span className="font-semibold">{money(row.amount, locale)}</span>,
            },
          }))}
          toolbar={
            <TableToolbar
              searchLabel={t('search')}
              dateRange
              exportHref="/api/panel/export/payouts"
            />
          }
        />
      </section>
    </>
  );
}
