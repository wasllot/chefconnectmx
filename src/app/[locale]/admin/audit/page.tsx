import { getTranslations, setRequestLocale } from 'next-intl/server';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { dateTime } from '@/components/panel/format';
import { PageHeader } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.audit');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

/** Familias de acciones de la bitácora (prefijo de `action`). */
const ACTION_FAMILIES = [
  'booking',
  'refund',
  'payment',
  'payout',
  'claim',
  'review',
  'ally',
  'user',
  // Contenido (páginas, globales, medios) y SEO.
  'cms',
  'seo',
] as const;
const ENTITIES = [
  'booking',
  'ally',
  'claim',
  'review',
  'user',
  'page',
  'media',
  'redirect',
] as const;

const SPEC = {
  sorts: ['createdAt'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: {
    action: ACTION_FAMILIES.map((family) => `${family}.`),
    entity: [...ENTITIES],
    actorId: 'uuid',
  },
} as const;

/** Detalle de la bitácora en una línea legible (`clave: valor`), sin perder nada. */
function detailText(detail: Readonly<Record<string, unknown>>): string {
  return Object.entries(detail)
    .map(
      ([key, value]) =>
        `${key}: ${typeof value === 'object' ? JSON.stringify(value) : String(value)}`,
    )
    .join(' · ');
}

/** Bitácora (RF-17): quién hizo qué y cuándo, con filtros por familia de acción, entidad, persona y periodo. */
export default async function AdminAuditPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/audit', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.audit');
  const roles = await getTranslations('panel.roles');
  const { panels } = await getContainer();

  const header = <PageHeader title={t('title')} description={t('description')} />;
  const page = await panels.table('audit', query);

  const columns: DataTableColumn[] = [
    {
      id: 'createdAt',
      header: t('columns.createdAt'),
      sortKey: 'createdAt',
      firstDir: 'desc',
      hideable: false,
    },
    { id: 'actor', header: t('columns.actor') },
    { id: 'action', header: t('columns.action') },
    { id: 'entity', header: t('columns.entity') },
    { id: 'detail', header: t('columns.detail') },
  ];

  return (
    <>
      {header}
      <DataTable
        caption={t('title')}
        columns={columns}
        total={page.total}
        page={query.page}
        perPage={query.perPage}
        sort={query.sort}
        dir={query.dir}
        rows={page.items.map((row) => ({
          id: String(row.id),
          cells: {
            createdAt: (
              <span className="whitespace-nowrap tabular-nums">
                {dateTime(row.createdAt, locale)}
              </span>
            ),
            actor: row.actor ? (
              <span className="block whitespace-nowrap">
                <span className="block font-medium text-ink">{row.actor.fullName}</span>
                <span className="text-xs text-stone">{roles(row.actor.role)}</span>
              </span>
            ) : (
              <Badge>{t('system')}</Badge>
            ),
            action: (
              <code className="rounded bg-cream px-1.5 py-0.5 text-xs text-ink">{row.action}</code>
            ),
            entity:
              row.entity === 'booking' && row.entityId ? (
                <Link
                  href={`/admin/bookings/${row.entityId}`}
                  className="font-medium whitespace-nowrap text-brand-700 hover:underline"
                >
                  {row.entityId}
                </Link>
              ) : (
                <span className="text-xs whitespace-nowrap text-stone">
                  {row.entity}
                  {row.entityId && ` · ${row.entityId.slice(0, 8)}…`}
                </span>
              ),
            detail: (
              <span
                className="block max-w-[28rem] truncate font-mono text-xs text-stone"
                title={detailText(row.detail)}
              >
                {detailText(row.detail) || '—'}
              </span>
            ),
          },
        }))}
        toolbar={
          <TableToolbar
            searchLabel={t('search')}
            dateRange
            exportHref="/api/panel/export/audit"
            filters={[
              {
                key: 'action',
                label: t('columns.action'),
                options: ACTION_FAMILIES.map((family) => ({
                  value: `${family}.`,
                  label: t(`families.${family}`),
                })),
              },
              {
                key: 'entity',
                label: t('columns.entity'),
                options: ENTITIES.map((entity) => ({
                  value: entity,
                  label: t(`entities.${entity}`),
                })),
              },
            ]}
          />
        }
      />
    </>
  );
}
