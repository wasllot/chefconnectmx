import { CheckCheck, Paperclip, ShieldCheck } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { CLAIM_OUTCOMES } from '@/application/ports/money-risk';
import { ClaimAllyResponse, ClaimEvidenceList } from '@/components/claims/claim-parts';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, duration, money } from '@/components/panel/format';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardFooter, CardHeader } from '@/components/ui/card';
import { FieldHint, Input, Label, NativeSelect, Textarea } from '@/components/ui/field';
import { CLAIM_TYPES } from '@/domain/booking/claims';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { resolveClaimWithOutcomeAction } from '@/web/actions/money-risk';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.claims');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

/** Plazo de atención de una reclamación (el de la cola de trabajo). */
const SLA_HOURS = 24;

const SPEC = {
  sorts: ['createdAt', 'resolvedAt'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: { status: ['open', 'resolved'], type: [...CLAIM_TYPES] },
} as const;

/** Montos en pesos con hasta dos decimales (la API recibe centavos; la acción convierte). */
const PESOS_PATTERN = '[0-9]+([.][0-9]{1,2})?';

/**
 * Reclamaciones (M-03): las abiertas (pago al aliado en pausa) con la evidencia de ambas partes, la versión del aliado y su
 * plazo, y la resolución con un resultado tipificado (reembolso parcial o total, crédito o sin cambio, con el descuento al
 * aliado); debajo, el historial completo con filtros.
 */
export default async function AdminClaimsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/claims', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.claims');
  const parts = await getTranslations('panel.claimParts');
  const legacy = await getTranslations('admin.claims');
  const { moneyRisk, panels, clock } = await getContainer();
  const now = clock.now();
  const [open, history] = await Promise.all([
    moneyRisk.listClaims({ status: 'open' }),
    panels.table('claims', query),
  ]);
  // Las más antiguas primero: son las que vencen su plazo de atención.
  const queue = [...open].sort((a, b) => a.createdAt.getTime() - b.createdAt.getTime());

  const columns: DataTableColumn[] = [
    { id: 'folio', header: t('columns.folio'), hideable: false },
    { id: 'type', header: t('columns.type') },
    { id: 'parties', header: t('columns.parties') },
    { id: 'description', header: t('columns.description') },
    { id: 'status', header: t('columns.status') },
    { id: 'createdAt', header: t('columns.createdAt'), sortKey: 'createdAt', firstDir: 'desc' },
    { id: 'resolution', header: t('columns.resolution') },
    { id: 'resolvedAt', header: t('columns.resolvedAt'), sortKey: 'resolvedAt', firstDir: 'desc' },
  ];

  return (
    <>
      <PageHeader title={t('title')} description={t('description')} />

      <section aria-labelledby="open-title">
        <SectionTitle id="open-title" title={legacy('open')} />
        {queue.length === 0 ? (
          <EmptyState
            compact
            icon={ShieldCheck}
            title={t('noneOpen')}
            description={t('noneOpenHint')}
          />
        ) : (
          <ul className="grid gap-5 xl:grid-cols-2">
            {queue.map((claim) => {
              const ageHours = (now.getTime() - claim.createdAt.getTime()) / 3_600_000;
              const maxCharge = claim.allyPayout.min(claim.refundable);
              return (
                <li key={claim.id} id={`claim-${claim.id}`}>
                  <Card className="flex h-full flex-col">
                    <CardHeader>
                      <div className="min-w-0">
                        <p className="flex flex-wrap items-center gap-2">
                          <Link
                            href={`/admin/bookings/${claim.folio}`}
                            className="text-lg font-semibold text-brand-700 hover:underline"
                          >
                            {claim.folio}
                          </Link>
                          <Badge tone="warning">{legacy(`types.${claim.type}`)}</Badge>
                        </p>
                        <p className="mt-1 text-sm text-stone">
                          {legacy('by', { name: claim.openedByName, ally: claim.allyName })}
                        </p>
                      </div>
                      <div className="flex flex-col items-end gap-1.5">
                        <Badge tone={ageHours > SLA_HOURS ? 'danger' : 'info'} dot>
                          {t('age', { time: duration(ageHours * 60, locale) })}
                        </Badge>
                        <Badge tone={claim.allyResponse === null ? 'neutral' : 'gold'}>
                          {claim.allyResponse === null ? t('awaitingAlly') : t('allyAnswered')}
                        </Badge>
                      </div>
                    </CardHeader>
                    <CardContent className="flex-1 space-y-4">
                      <p className="rounded-xl bg-cream px-4 py-3 text-sm leading-relaxed whitespace-pre-line text-ink">
                        {claim.description}
                      </p>
                      <div>
                        <p className="mb-2 inline-flex items-center gap-1.5 text-xs font-semibold tracking-wide text-stone uppercase">
                          <Paperclip className="size-3.5" aria-hidden="true" />
                          {parts('evidenceTitle')}
                        </p>
                        <ClaimEvidenceList evidence={claim.evidence} locale={locale} />
                      </div>
                      <ClaimAllyResponse claim={claim} locale={locale} now={now} />
                    </CardContent>
                    <CardFooter>
                      <form
                        action={resolveClaimWithOutcomeAction.bind(null, locale, claim.id)}
                        className="grid w-full gap-3 sm:grid-cols-2"
                      >
                        <div className="sm:col-span-2">
                          <Label htmlFor={`outcome-${claim.id}`}>{t('outcome')}</Label>
                          <NativeSelect
                            id={`outcome-${claim.id}`}
                            name="outcome"
                            defaultValue="no_change"
                            required
                          >
                            {CLAIM_OUTCOMES.map((outcome) => (
                              <option key={outcome} value={outcome}>
                                {parts(`outcome.${outcome}`)}
                              </option>
                            ))}
                          </NativeSelect>
                        </div>
                        <div>
                          <Label htmlFor={`amount-${claim.id}`}>{t('amount')}</Label>
                          <Input
                            id={`amount-${claim.id}`}
                            name="amount"
                            inputMode="decimal"
                            pattern={PESOS_PATTERN}
                            autoComplete="off"
                          />
                          <FieldHint>
                            {t('amountHint', { amount: money(claim.refundable, locale) })}
                          </FieldHint>
                        </div>
                        <div>
                          <Label htmlFor={`charge-${claim.id}`}>{t('allyCharge')}</Label>
                          <Input
                            id={`charge-${claim.id}`}
                            name="allyCharge"
                            inputMode="decimal"
                            pattern={PESOS_PATTERN}
                            autoComplete="off"
                          />
                          <FieldHint>
                            {t('allyChargeHint', { amount: money(maxCharge, locale) })}
                          </FieldHint>
                        </div>
                        <div className="sm:col-span-2">
                          <Label htmlFor={`res-${claim.id}`}>{legacy('resolution')}</Label>
                          <Textarea
                            id={`res-${claim.id}`}
                            name="resolution"
                            required
                            minLength={3}
                            maxLength={2000}
                            rows={2}
                          />
                          <FieldHint>{t('resolutionHint')}</FieldHint>
                        </div>
                        <div className="sm:col-span-2">
                          <SubmitButton
                            label={legacy('resolve')}
                            icon={<CheckCheck aria-hidden="true" />}
                          />
                        </div>
                      </form>
                    </CardFooter>
                  </Card>
                </li>
              );
            })}
          </ul>
        )}
      </section>

      <section aria-labelledby="claims-history" className="mt-10">
        <SectionTitle id="claims-history" title={t('history')} />
        <DataTable
          caption={t('history')}
          columns={columns}
          total={history.total}
          page={query.page}
          perPage={query.perPage}
          sort={query.sort}
          dir={query.dir}
          rows={history.items.map((claim) => ({
            id: claim.id,
            tone: claim.status === 'open' ? ('warning' as const) : undefined,
            cells: {
              folio: (
                <Link
                  href={`/admin/bookings/${claim.folio}`}
                  className="font-semibold whitespace-nowrap text-brand-700 hover:underline"
                >
                  {claim.folio}
                </Link>
              ),
              type: legacy(`types.${claim.type}`),
              parties: (
                <span className="block max-w-48 text-xs">
                  <span className="block truncate text-ink">{claim.openedByName}</span>
                  <span className="block truncate text-stone">{claim.allyName}</span>
                </span>
              ),
              description: (
                <span className="block max-w-72 truncate">
                  {claim.description}
                  {claim.evidencePaths.length > 0 && (
                    <span className="ml-1.5 text-xs text-stone">
                      · {t('evidence', { count: claim.evidencePaths.length })}
                    </span>
                  )}
                </span>
              ),
              status: (
                <Badge tone={claim.status === 'open' ? 'warning' : 'success'} dot>
                  {t(`status.${claim.status}`)}
                </Badge>
              ),
              createdAt: (
                <span className="whitespace-nowrap">{dateTime(claim.createdAt, locale)}</span>
              ),
              resolution: (
                <span className="block max-w-72 truncate text-stone">
                  {claim.resolution ?? '—'}
                </span>
              ),
              resolvedAt: claim.resolvedAt ? (
                <span className="whitespace-nowrap text-stone">
                  {dateTime(claim.resolvedAt, locale)}
                  {claim.resolvedByName && (
                    <span className="block text-xs">{claim.resolvedByName}</span>
                  )}
                </span>
              ) : (
                '—'
              ),
            },
          }))}
          toolbar={
            <TableToolbar
              searchLabel={t('search')}
              exportHref="/api/panel/export/claims"
              filters={[
                {
                  key: 'status',
                  label: t('columns.status'),
                  options: (['open', 'resolved'] as const).map((s) => ({
                    value: s,
                    label: t(`status.${s}`),
                  })),
                },
                {
                  key: 'type',
                  label: t('columns.type'),
                  options: CLAIM_TYPES.map((type) => ({
                    value: type,
                    label: legacy(`types.${type}`),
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
