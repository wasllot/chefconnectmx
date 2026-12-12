import { FlaskConical, Mail, RotateCw, X } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { EMAIL_STATUSES, type EmailDetail, type EmailStatus } from '@/application/ports/money-risk';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, integer } from '@/components/panel/format';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { resendEmailAction, setMailOutageAction } from '@/web/actions/money-risk';
import { panelMetadata } from '@/web/panel/page-metadata';
import { first, readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.emails');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const STATUS_TONES: Readonly<Record<EmailStatus, BadgeTone>> = {
  pending: 'warning',
  sent: 'success',
  failed: 'danger',
};

const SPEC = {
  // La API lista siempre los más recientes primero.
  sorts: ['createdAt'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: { status: [...EMAIL_STATUSES], kind: 'any' },
} as const;

const isStatus = (value: string | undefined): value is EmailStatus =>
  (EMAIL_STATUSES as readonly string[]).includes(value ?? '');

/**
 * Correos (M-07): la bandeja de salida transaccional con el estado de entrega de cada correo (pendiente, enviado o fallido),
 * sus intentos y el último error; el detalle con el texto y el HTML (en un marco aislado, sin scripts) y «Reenviar» para los
 * fallidos. En desarrollo, un interruptor simula el servidor de correo caído.
 */
export default async function AdminEmailsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/emails', ['admin']);
  const raw = await searchParams;
  const query = readTableQuery(raw, SPEC);

  const t = await getTranslations('panel.emails');
  const { moneyRisk, dev } = await getContainer();
  const status = query.filters['status'];
  const selectedId = Number(first(raw['id']));
  const [list, detail, down] = await Promise.all([
    moneyRisk.listEmails({
      status: isStatus(status) ? [status] : undefined,
      kind: query.filters['kind'],
      q: query.q || undefined,
      page: query.page,
      perPage: query.perPage,
    }),
    Number.isSafeInteger(selectedId) && selectedId > 0
      ? moneyRisk.getEmail(selectedId)
      : Promise.resolve(null),
    dev ? moneyRisk.mailOutage() : Promise.resolve(null),
  ]);

  // Parámetros actuales (filtros, página) para conservarlos al abrir o cerrar el detalle.
  const current: Record<string, string> = {};
  for (const [key, value] of Object.entries(raw)) {
    const v = first(value);
    if (v !== undefined && key !== 'id' && key !== 'ok' && key !== 'error') current[key] = v;
  }
  const withId = (id: number) => ({
    pathname: '/admin/emails',
    query: { ...current, id: String(id) },
  });
  const filtered = query.q !== '' || status !== undefined || query.filters['kind'] !== undefined;
  const totalAll = list.counts.pending + list.counts.sent + list.counts.failed;

  const columns: DataTableColumn[] = [
    { id: 'createdAt', header: t('columns.createdAt'), hideable: false },
    { id: 'to', header: t('columns.to') },
    { id: 'subject', header: t('columns.subject') },
    { id: 'kind', header: t('columns.kind') },
    { id: 'status', header: t('columns.status') },
    { id: 'attempts', header: t('columns.attempts'), align: 'end' },
    { id: 'lastError', header: t('columns.lastError') },
    { id: 'when', header: t('columns.when') },
    { id: 'actions', header: t('columns.actions'), hideable: false, srOnlyHeader: true },
  ];

  return (
    <>
      <PageHeader title={t('title')} description={t('description')}>
        <ul className="mt-5 flex flex-wrap gap-2" aria-label={t('countsLabel')}>
          {EMAIL_STATUSES.map((s) => (
            <li key={s}>
              <Badge tone={STATUS_TONES[s]} dot>
                {t(`status.${s}`)} · {integer(list.counts[s], locale)}
              </Badge>
            </li>
          ))}
        </ul>
      </PageHeader>

      {detail && <EmailPanel detail={detail} locale={locale} closeQuery={current} />}

      <section aria-labelledby="emails-title" className={detail ? 'mt-10' : undefined}>
        <SectionTitle id="emails-title" title={t('tableTitle')} description={t('tableHint')} />
        {totalAll === 0 && !filtered ? (
          <EmptyState icon={Mail} title={t('none')} description={t('noneHint')} />
        ) : (
          <DataTable
            caption={t('tableTitle')}
            columns={columns}
            total={list.total}
            page={query.page}
            perPage={query.perPage}
            rows={list.items.map((row) => ({
              id: String(row.id),
              tone: row.status === 'failed' ? ('danger' as const) : undefined,
              cells: {
                createdAt: (
                  <Link
                    href={withId(row.id)}
                    className="font-medium whitespace-nowrap text-brand-700 hover:underline"
                  >
                    {dateTime(row.createdAt, locale)}
                  </Link>
                ),
                to: <span className="block max-w-48 truncate">{row.to}</span>,
                subject: (
                  <Link
                    href={withId(row.id)}
                    className="block max-w-72 truncate text-ink hover:underline"
                    title={row.subject}
                  >
                    {row.subject}
                  </Link>
                ),
                kind: <span className="font-mono text-xs text-stone">{row.kind}</span>,
                status: (
                  <Badge tone={STATUS_TONES[row.status]} dot>
                    {t(`status.${row.status}`)}
                  </Badge>
                ),
                attempts: <span className="tabular-nums">{row.attempts}</span>,
                lastError: row.lastError ? (
                  <span
                    className="block max-w-56 truncate text-xs text-danger"
                    title={row.lastError}
                  >
                    {row.lastError}
                  </span>
                ) : (
                  '—'
                ),
                when: (
                  <span className="text-xs whitespace-nowrap text-stone">
                    {row.sentAt
                      ? t('sentOn', { date: dateTime(row.sentAt, locale) })
                      : row.nextAttemptAt && row.status === 'pending'
                        ? t('nextAttempt', { date: dateTime(row.nextAttemptAt, locale) })
                        : '—'}
                  </span>
                ),
                actions: (
                  <span className="flex items-center justify-end gap-2">
                    <Button asChild size="sm" variant="ghost">
                      <Link href={withId(row.id)}>{t('view')}</Link>
                    </Button>
                    {row.status === 'failed' && (
                      <form action={resendEmailAction.bind(null, locale, row.id)}>
                        <SubmitButton
                          label={t('resend')}
                          size="sm"
                          variant="secondary"
                          icon={<RotateCw aria-hidden="true" />}
                        />
                      </form>
                    )}
                  </span>
                ),
              },
            }))}
            toolbar={
              <TableToolbar
                searchLabel={t('search')}
                filters={[
                  {
                    key: 'status',
                    label: t('columns.status'),
                    options: EMAIL_STATUSES.map((s) => ({ value: s, label: t(`status.${s}`) })),
                  },
                  {
                    key: 'kind',
                    label: t('columns.kind'),
                    options: list.kinds.map((kind) => ({ value: kind, label: kind })),
                  },
                ]}
              />
            }
          />
        )}
      </section>

      {dev && (
        <section aria-labelledby="dev-mail-title" className="mt-10 max-w-xl">
          <Card className="border-dashed">
            <CardHeader>
              <CardTitle id="dev-mail-title" className="flex items-center gap-2">
                <FlaskConical className="size-4 text-brand-700" aria-hidden="true" />
                {t('dev.title')}
              </CardTitle>
              {down !== null && (
                <Badge tone={down ? 'danger' : 'success'} dot>
                  {down ? t('dev.down') : t('dev.up')}
                </Badge>
              )}
            </CardHeader>
            <CardContent className="space-y-3 pb-5">
              <p className="text-sm text-stone">{t('dev.description')}</p>
              {down === null ? (
                <p className="text-sm text-stone">{t('dev.unavailable')}</p>
              ) : (
                <form action={setMailOutageAction.bind(null, locale, !down)}>
                  <SubmitButton
                    label={down ? t('dev.restore') : t('dev.breakIt')}
                    variant={down ? 'primary' : 'danger'}
                    size="sm"
                  />
                </form>
              )}
            </CardContent>
          </Card>
        </section>
      )}
    </>
  );
}

/** Detalle de un correo: encabezados, versión de texto, versión HTML aislada y «Reenviar» si falló. */
async function EmailPanel({
  detail,
  locale,
  closeQuery,
}: {
  detail: EmailDetail;
  locale: Locale;
  closeQuery: Record<string, string>;
}) {
  const t = await getTranslations('panel.emails');
  const rows: ReadonlyArray<readonly [string, string]> = [
    [t('detail.to'), detail.to],
    [t('detail.kind'), detail.kind],
    [t('detail.createdAt'), dateTime(detail.createdAt, locale)],
    [t('detail.attempts'), String(detail.attempts)],
    [t('detail.sentAt'), detail.sentAt ? dateTime(detail.sentAt, locale) : '—'],
    [
      t('detail.nextAttemptAt'),
      detail.nextAttemptAt && detail.status === 'pending'
        ? dateTime(detail.nextAttemptAt, locale)
        : '—',
    ],
  ];

  return (
    <section aria-labelledby="email-detail-title">
      <Card>
        <CardHeader>
          <div className="min-w-0">
            <p className="text-xs font-semibold tracking-[0.12em] text-brand-700 uppercase">
              {t('detail.eyebrow', { id: detail.id })}
            </p>
            <CardTitle id="email-detail-title" className="mt-1 text-lg">
              {detail.subject}
            </CardTitle>
          </div>
          <div className="flex flex-wrap items-center gap-2">
            <Badge tone={STATUS_TONES[detail.status]} dot>
              {t(`status.${detail.status}`)}
            </Badge>
            {detail.status === 'failed' && (
              <form action={resendEmailAction.bind(null, locale, detail.id)}>
                <SubmitButton
                  label={t('resend')}
                  size="sm"
                  icon={<RotateCw aria-hidden="true" />}
                />
              </form>
            )}
            <Button asChild size="sm" variant="ghost">
              <Link href={{ pathname: '/admin/emails', query: closeQuery }}>
                <X aria-hidden="true" />
                {t('detail.close')}
              </Link>
            </Button>
          </div>
        </CardHeader>
        <CardContent className="space-y-5 pt-4 pb-6">
          <dl className="grid gap-x-8 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
            {rows.map(([label, value]) => (
              <div key={label} className="min-w-0">
                <dt className="text-stone">{label}</dt>
                <dd className="truncate font-medium text-ink" title={value}>
                  {value}
                </dd>
              </div>
            ))}
          </dl>
          {detail.lastError && (
            <p className="rounded-xl bg-danger/8 px-4 py-3 text-sm text-danger">
              <span className="font-semibold">{t('detail.lastError')}: </span>
              {detail.lastError}
            </p>
          )}
          <div className="grid gap-5 xl:grid-cols-2">
            <div>
              <h3 className="mb-2 text-sm font-semibold text-ink">{t('detail.text')}</h3>
              <pre className="max-h-[32rem] overflow-auto rounded-xl border border-line bg-cream/60 p-4 text-xs leading-relaxed whitespace-pre-wrap text-ink">
                {detail.text}
              </pre>
            </div>
            <div>
              <h3 className="mb-2 text-sm font-semibold text-ink">{t('detail.html')}</h3>
              {/* Marco aislado: `sandbox` vacío impide scripts, formularios y navegación del correo. */}
              <iframe
                title={t('detail.htmlFrame')}
                sandbox=""
                srcDoc={detail.html}
                className="h-[32rem] w-full rounded-xl border border-line bg-white"
              />
            </div>
          </div>
        </CardContent>
      </Card>
    </section>
  );
}
