import {
  AlarmClock,
  CheckCheck,
  Download,
  FlaskConical,
  Hourglass,
  Scale,
  Send,
  ShieldAlert,
  XCircle,
} from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import {
  DISPUTE_STATUSES,
  type DisputeRow,
  type DisputeStatus,
} from '@/application/ports/money-risk';
import { Countdown } from '@/components/panel/countdown';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, integer, money } from '@/components/panel/format';
import { ActionDialog, SubmitButton } from '@/components/panel/forms/action-dialog';
import { KpiCard } from '@/components/panel/kpi-card';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input, Label } from '@/components/ui/field';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { changeDisputeStatusAction, simulateChargebackAction } from '@/web/actions/money-risk';
import { panelMetadata } from '@/web/panel/page-metadata';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.disputes');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const DUE = ['overdue', 'soon'] as const;
const ACTIVE: readonly DisputeStatus[] = ['open', 'submitted'];
const STATUS_TONES: Readonly<Record<DisputeStatus, BadgeTone>> = {
  open: 'danger',
  submitted: 'warning',
  won: 'success',
  lost: 'neutral',
};

const SPEC = {
  // La API ordena siempre por urgencia (en curso primero, plazo más cercano); no hay orden por columna.
  sorts: ['deadline'],
  defaultSort: 'deadline',
  defaultDir: 'asc',
  filters: { status: [...DISPUTE_STATUSES], due: [...DUE] },
} as const;

const isStatus = (value: string | undefined): value is DisputeStatus =>
  (DISPUTE_STATUSES as readonly string[]).includes(value ?? '');
const isDue = (value: string | undefined): value is (typeof DUE)[number] =>
  (DUE as readonly string[]).includes(value ?? '');

/**
 * Contracargos (M-04): avisos de Mercado Pago con su cuenta regresiva en días corridos, el pago al aliado retenido mientras la
 * disputa siga en curso, el paquete de evidencia para descargar y el registro del avance (evidencia enviada, ganado, perdido).
 */
export default async function AdminDisputesPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/disputes', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.disputes');
  const { moneyRisk, clock, dev } = await getContainer();
  const status = query.filters['status'];
  const due = query.filters['due'];
  const list = await moneyRisk.listDisputes({
    status: isStatus(status) ? [status] : undefined,
    due: isDue(due) ? due : undefined,
    q: query.q || undefined,
    page: query.page,
    perPage: query.perPage,
  });
  const now = clock.now().toISOString();
  const filtered = query.q !== '' || status !== undefined || due !== undefined;

  const columns: DataTableColumn[] = [
    { id: 'folio', header: t('columns.folio'), hideable: false },
    { id: 'parties', header: t('columns.parties') },
    { id: 'amount', header: t('columns.amount'), align: 'end' },
    { id: 'status', header: t('columns.status') },
    { id: 'deadline', header: t('columns.deadline') },
    { id: 'provider', header: t('columns.provider') },
    { id: 'actions', header: t('columns.actions'), hideable: false, srOnlyHeader: true },
  ];

  const deadlineCell = (row: DisputeRow) =>
    ACTIVE.includes(row.status) ? (
      <span className="flex flex-col items-start gap-1">
        <Countdown deadline={row.deadlineAt.toISOString()} now={now} label={t('deadlineLabel')} />
        <span className="text-xs whitespace-nowrap text-stone">
          {dateTime(row.deadlineAt, locale)}
        </span>
      </span>
    ) : (
      <span className="block max-w-64 text-xs text-stone">
        {row.resolvedAt && (
          <span className="block whitespace-nowrap">
            {t('resolvedOn', { date: dateTime(row.resolvedAt, locale) })}
          </span>
        )}
        {row.resolution && (
          <span className="block truncate" title={row.resolution}>
            {row.resolution}
          </span>
        )}
        {row.resolvedByName && <span className="block">{row.resolvedByName}</span>}
      </span>
    );

  const actionsCell = (row: DisputeRow) => (
    <span className="flex flex-wrap items-center justify-end gap-2">
      <Button asChild size="sm" variant="secondary">
        <a href={`/api/admin/disputes/${row.id}/evidence`} download>
          <Download aria-hidden="true" />
          {t('evidence')}
        </a>
      </Button>
      {row.status === 'open' && (
        <form action={changeDisputeStatusAction.bind(null, locale, row.id, 'submitted')}>
          <SubmitButton
            label={t('markSubmitted')}
            size="sm"
            variant="secondary"
            icon={<Send aria-hidden="true" />}
          />
        </form>
      )}
      {ACTIVE.includes(row.status) && (
        <>
          <ActionDialog
            triggerLabel={t('markWon')}
            triggerIcon={<CheckCheck aria-hidden="true" />}
            title={t('wonTitle', { reference: row.folio ?? row.providerDisputeId })}
            description={t('wonDescription')}
            action={changeDisputeStatusAction.bind(null, locale, row.id, 'won')}
            fields={[
              {
                name: 'note',
                label: t('note'),
                type: 'textarea',
                required: true,
                minLength: 3,
                maxLength: 2000,
              },
            ]}
            submitLabel={t('markWon')}
          />
          <ActionDialog
            triggerLabel={t('markLost')}
            triggerVariant="danger"
            triggerIcon={<XCircle aria-hidden="true" />}
            title={t('lostTitle', { reference: row.folio ?? row.providerDisputeId })}
            description={t('lostDescription')}
            action={changeDisputeStatusAction.bind(null, locale, row.id, 'lost')}
            fields={[
              {
                name: 'note',
                label: t('note'),
                type: 'textarea',
                required: true,
                minLength: 3,
                maxLength: 2000,
              },
            ]}
            submitLabel={t('markLost')}
            submitVariant="danger"
          />
        </>
      )}
    </span>
  );

  return (
    <>
      <PageHeader title={t('title')} description={t('description')} />

      <section aria-label={t('summaryLabel')} className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <KpiCard
          label={t('kpi.active')}
          value={integer(list.summary.active, locale)}
          icon={Scale}
          hint={t('kpi.activeHint')}
          emphasis
        />
        <KpiCard
          label={t('kpi.overdue')}
          value={integer(list.summary.overdue, locale)}
          icon={AlarmClock}
          hint={t('kpi.overdueHint')}
        />
        <KpiCard
          label={t('kpi.dueSoon')}
          value={integer(list.summary.dueSoon, locale)}
          icon={Hourglass}
          hint={t('kpi.dueSoonHint')}
        />
        <KpiCard
          label={t('kpi.amount')}
          value={money(list.summary.activeAmount, locale)}
          icon={ShieldAlert}
          hint={t('kpi.amountHint')}
        />
      </section>

      <section aria-labelledby="disputes-title" className="mt-8">
        <SectionTitle id="disputes-title" title={t('tableTitle')} description={t('tableHint')} />
        {list.total === 0 && !filtered ? (
          <EmptyState icon={Scale} title={t('none')} description={t('noneHint')} />
        ) : (
          <DataTable
            caption={t('tableTitle')}
            columns={columns}
            total={list.total}
            page={query.page}
            perPage={query.perPage}
            rows={list.items.map((row) => ({
              id: row.id,
              tone:
                ACTIVE.includes(row.status) && row.deadlineAt.getTime() < clock.now().getTime()
                  ? ('danger' as const)
                  : row.status === 'won' || row.status === 'lost'
                    ? ('muted' as const)
                    : undefined,
              cells: {
                folio: row.folio ? (
                  <Link
                    href={`/admin/bookings/${row.folio}`}
                    className="font-semibold whitespace-nowrap text-brand-700 hover:underline"
                  >
                    {row.folio}
                  </Link>
                ) : (
                  <Badge tone="danger">{t('noBooking')}</Badge>
                ),
                parties: (
                  <span className="block max-w-48 text-xs">
                    <span className="block truncate text-ink">{row.allyName ?? '—'}</span>
                    <span className="block truncate text-stone">{row.dinerName ?? '—'}</span>
                  </span>
                ),
                amount: (
                  <span className="flex flex-col items-end gap-1">
                    <span className="font-semibold">{money(row.amount, locale)}</span>
                    {row.allyPaid && (
                      <Badge tone="warning" title={t('allyPaidHint')}>
                        {t('allyPaid')}
                      </Badge>
                    )}
                  </span>
                ),
                status: (
                  <span className="flex flex-col items-start gap-1">
                    <Badge tone={STATUS_TONES[row.status]} dot>
                      {t(`status.${row.status}`)}
                    </Badge>
                    {row.submittedAt && (
                      <span className="text-xs whitespace-nowrap text-stone">
                        {t('submittedOn', { date: dateTime(row.submittedAt, locale) })}
                      </span>
                    )}
                  </span>
                ),
                deadline: deadlineCell(row),
                provider: (
                  <span className="block max-w-56 font-mono text-xs text-stone">
                    <span className="block truncate" title={row.providerDisputeId}>
                      {row.provider} · {row.providerDisputeId}
                    </span>
                    {row.providerPaymentId && (
                      <span className="block truncate" title={row.providerPaymentId}>
                        {t('payment', { id: row.providerPaymentId })}
                      </span>
                    )}
                    {row.providerStatus && <span className="block">{row.providerStatus}</span>}
                    <span className="block font-sans">
                      {t('openedOn', { date: dateTime(row.openedAt, locale) })}
                    </span>
                  </span>
                ),
                actions: actionsCell(row),
              },
            }))}
            toolbar={
              <TableToolbar
                searchLabel={t('search')}
                filters={[
                  {
                    key: 'status',
                    label: t('columns.status'),
                    options: DISPUTE_STATUSES.map((s) => ({ value: s, label: t(`status.${s}`) })),
                  },
                  {
                    key: 'due',
                    label: t('dueFilter'),
                    options: DUE.map((d) => ({ value: d, label: t(`due.${d}`) })),
                  },
                ]}
              />
            }
          />
        )}
      </section>

      {dev && (
        <section aria-labelledby="dev-title" className="mt-10 max-w-xl">
          <Card className="border-dashed">
            <CardHeader>
              <CardTitle id="dev-title" className="flex items-center gap-2">
                <FlaskConical className="size-4 text-brand-700" aria-hidden="true" />
                {t('dev.title')}
              </CardTitle>
            </CardHeader>
            <CardContent className="space-y-3 pb-5">
              <p className="text-sm text-stone">{t('dev.description')}</p>
              <form
                action={simulateChargebackAction.bind(null, locale)}
                className="flex items-end gap-3"
              >
                <div className="flex-1">
                  <Label htmlFor="dev-folio">{t('dev.folio')}</Label>
                  <Input
                    id="dev-folio"
                    name="folio"
                    required
                    minLength={4}
                    maxLength={32}
                    autoComplete="off"
                    placeholder="CCMX-…"
                  />
                </div>
                <SubmitButton label={t('dev.submit')} variant="secondary" />
              </form>
            </CardContent>
          </Card>
        </section>
      )}
    </>
  );
}
