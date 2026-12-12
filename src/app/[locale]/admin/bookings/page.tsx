import { MessageSquareWarning, Star } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { dateOnly, dateTime, money, timeOnly } from '@/components/panel/format';
import { PageHeader } from '@/components/panel/page-header';
import { BookingStatusPill } from '@/components/panel/status-pill';
import { Tooltip } from '@/components/ui/tooltip';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import { BOOKING_STATUSES } from '@/domain/booking/booking';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.bookings');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const SPEC = {
  sorts: ['createdAt', 'startsAt', 'total', 'folio', 'status'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: { status: [...BOOKING_STATUSES], allyType: [...ALLY_TYPES], zone: 'any' },
} as const;

/** Reservas: tabla con búsqueda, filtros, orden y paginación en la URL; cada folio abre su detalle con historial. */
export default async function AdminBookingsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/bookings', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.bookings');
  const status = await getTranslations('panel.bookingStatus');
  const types = await getTranslations('allyTypes');
  const { panels, catalog } = await getContainer();

  const [page, zones] = await Promise.all([panels.table('bookings', query), catalog.listZones()]);

  const columns: DataTableColumn[] = [
    { id: 'folio', header: t('columns.folio'), sortKey: 'folio', hideable: false },
    { id: 'startsAt', header: t('columns.startsAt'), sortKey: 'startsAt', firstDir: 'desc' },
    { id: 'diner', header: t('columns.diner') },
    { id: 'ally', header: t('columns.ally') },
    { id: 'package', header: t('columns.package') },
    { id: 'zone', header: t('columns.zone') },
    { id: 'guests', header: t('columns.guests'), align: 'end' },
    { id: 'total', header: t('columns.total'), sortKey: 'total', firstDir: 'desc', align: 'end' },
    { id: 'status', header: t('columns.status'), sortKey: 'status' },
    { id: 'createdAt', header: t('columns.createdAt'), sortKey: 'createdAt', firstDir: 'desc' },
  ];

  const rows = page.items.map((row) => ({
    id: row.id,
    tone: row.hasOpenClaim ? ('danger' as const) : undefined,
    cells: {
      folio: (
        <span className="flex items-center gap-1.5">
          <Link
            href={`/admin/bookings/${row.folio}`}
            className="font-semibold whitespace-nowrap text-brand-700 hover:underline"
          >
            {row.folio}
          </Link>
          {row.hasOpenClaim && (
            <Tooltip content={t('openClaim')}>
              {/* `role="img"`: un `span` sin rol no admite `aria-label` (axe: aria-prohibited-attr). */}
              <span role="img" className="text-danger" tabIndex={0} aria-label={t('openClaim')}>
                <MessageSquareWarning className="size-4" aria-hidden="true" />
              </span>
            </Tooltip>
          )}
          {row.hasReview && (
            <Tooltip content={t('reviewed')}>
              <span role="img" className="text-brand-700" tabIndex={0} aria-label={t('reviewed')}>
                <Star className="size-3.5" aria-hidden="true" />
              </span>
            </Tooltip>
          )}
        </span>
      ),
      startsAt: (
        <span className="whitespace-nowrap">
          <span className="block text-ink">{dateOnly(row.startsAt, locale)}</span>
          <span className="text-xs text-stone">
            {timeOnly(row.startsAt, locale)}–{timeOnly(row.endsAt, locale)}
          </span>
        </span>
      ),
      diner: (
        <span className="block max-w-48">
          <span className="block truncate font-medium text-ink">{row.diner.fullName}</span>
          <span className="block truncate text-xs text-stone">{row.diner.email}</span>
        </span>
      ),
      ally: (
        <span className="block max-w-44">
          <span className="block truncate font-medium text-ink">{row.ally.displayName}</span>
          <span className="text-xs text-stone">{types(row.ally.type)}</span>
        </span>
      ),
      package: (
        <span className="block max-w-44 truncate">{pickLocalized(row.package.name, locale)}</span>
      ),
      zone: <span className="whitespace-nowrap">{row.zone.name}</span>,
      guests: row.guests,
      total: (
        <span className="font-semibold whitespace-nowrap text-ink">{money(row.total, locale)}</span>
      ),
      status: <BookingStatusPill status={row.status} />,
      createdAt: (
        <span className="whitespace-nowrap text-stone">{dateTime(row.createdAt, locale)}</span>
      ),
    },
  }));

  return (
    <>
      <PageHeader title={t('title')} description={t('description')} />
      <DataTable
        caption={t('title')}
        columns={columns}
        rows={rows}
        total={page.total}
        page={query.page}
        perPage={query.perPage}
        sort={query.sort}
        dir={query.dir}
        toolbar={
          <TableToolbar
            searchLabel={t('search')}
            dateRange
            exportHref="/api/panel/export/bookings"
            filters={[
              {
                key: 'status',
                label: t('filters.status'),
                options: BOOKING_STATUSES.map((s) => ({ value: s, label: status(s) })),
              },
              {
                key: 'allyType',
                label: t('filters.allyType'),
                options: ALLY_TYPES.map((type) => ({ value: type, label: types(type) })),
              },
              {
                key: 'zone',
                label: t('filters.zone'),
                options: zones.map((zone) => ({ value: zone.slug, label: zone.name })),
              },
            ]}
          />
        }
      />
    </>
  );
}
