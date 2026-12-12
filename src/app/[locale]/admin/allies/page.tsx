import { Eye, EyeOff, ExternalLink, LayoutDashboard, TriangleAlert } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { decimal, integer, percent } from '@/components/panel/format';
import { ActionDialog, SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { SectionTabs } from '@/components/panel/section-tabs';
import { AllyStatusPill } from '@/components/panel/status-pill';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { ALLY_STATUSES } from '@/domain/ally/ally-profile';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { setAllyVisibilityAction, warnAllyAction } from '@/web/actions/admin';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { profilePath } from '@/web/site';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.allies');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const SPEC = {
  sorts: ['name', 'createdAt', 'rating', 'completed', 'warnings'],
  defaultSort: 'name',
  defaultDir: 'asc',
  filters: {
    status: [...ALLY_STATUSES],
    type: [...ALLY_TYPES],
    published: ['true', 'false'],
    zone: 'any',
  },
} as const;

/**
 * Aliados: directorio con desempeño (calificación, realizadas, aceptación), avisos y CLABE; ver su panel en solo
 * lectura, ocultar/mostrar el perfil y registrar avisos por contratación fuera de la plataforma. Las solicitudes de alta
 * están en su pestaña.
 */
export default async function AdminAlliesPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/allies', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.allies');
  const legacy = await getTranslations('admin.allies');
  const statusT = await getTranslations('panel.allyStatus');
  const types = await getTranslations('allyTypes');
  const { panels, admin, catalog, clock, rules } = await getContainer();

  const [page, zones, counts] = await Promise.all([
    panels.table('allies', query),
    catalog.listZones(),
    admin.counts(clock.now(), rules.payoutDelayHours),
  ]);

  const columns: DataTableColumn[] = [
    { id: 'name', header: t('columns.name'), sortKey: 'name', hideable: false },
    { id: 'type', header: t('columns.type') },
    { id: 'status', header: t('columns.status') },
    { id: 'zones', header: t('columns.zones') },
    {
      id: 'rating',
      header: t('columns.rating'),
      sortKey: 'rating',
      firstDir: 'desc',
      align: 'end',
    },
    {
      id: 'completed',
      header: t('columns.completed'),
      sortKey: 'completed',
      firstDir: 'desc',
      align: 'end',
    },
    { id: 'acceptance', header: t('columns.acceptance'), align: 'end' },
    {
      id: 'warnings',
      header: t('columns.warnings'),
      sortKey: 'warnings',
      firstDir: 'desc',
      align: 'end',
    },
    {
      id: 'actions',
      header: t('columns.actions'),
      srOnlyHeader: true,
      hideable: false,
      align: 'end',
    },
  ];

  const rows = page.items.map((ally) => ({
    id: ally.allyId,
    tone: ally.status === 'hidden' ? ('warning' as const) : undefined,
    cells: {
      name: (
        <span className="block max-w-60">
          <span className="block truncate font-semibold text-ink">{ally.displayName}</span>
          <span className="block truncate text-xs text-stone">{ally.email}</span>
        </span>
      ),
      type: types(ally.type),
      status: (
        <span className="flex flex-wrap items-center gap-1.5">
          <AllyStatusPill status={ally.status} />
          {ally.published ? (
            <Badge tone="gold">{legacy('published')}</Badge>
          ) : (
            ally.status === 'approved' && <Badge>{legacy('unpublished')}</Badge>
          )}
        </span>
      ),
      zones: (
        <span className="block max-w-48 truncate text-stone">{ally.zones.join(', ') || '—'}</span>
      ),
      rating:
        ally.rating === null ? (
          <span className="text-stone">—</span>
        ) : (
          <span className="whitespace-nowrap">
            {decimal(ally.rating, locale, 2)} ★{' '}
            <span className="text-xs text-stone">({ally.reviews})</span>
          </span>
        ),
      completed: (
        <span>
          {integer(ally.completed, locale)}
          <span className="text-xs text-stone"> / {integer(ally.requests, locale)}</span>
        </span>
      ),
      acceptance: percent(ally.acceptanceRate, locale),
      warnings:
        ally.warnings > 0 ? (
          <Badge tone="danger">
            <TriangleAlert aria-hidden="true" />
            {ally.warnings}
          </Badge>
        ) : (
          <span className="text-stone">0</span>
        ),
      actions: (
        <span className="flex items-center justify-end gap-1.5">
          {/* Vista de solo lectura de su panel (Hoy, Calendario, Ganancias, Reseñas): solo quien tiene panel. */}
          {(ally.status === 'approved' || ally.status === 'hidden') && (
            <Button asChild variant="ghost" size="sm">
              <Link
                href={`/admin/allies/${ally.allyId}/today`}
                aria-label={t('viewPanelLabel', { name: ally.displayName })}
              >
                <LayoutDashboard aria-hidden="true" />
                {t('viewPanel')}
              </Link>
            </Button>
          )}
          {ally.published && ally.status === 'approved' && (
            <Link
              href={profilePath(ally.type, ally.slug, locale)}
              className="inline-flex size-8 items-center justify-center rounded-lg text-stone hover:bg-night/5 hover:text-ink"
              aria-label={t('viewProfile', { name: ally.displayName })}
            >
              <ExternalLink className="size-4" aria-hidden="true" />
            </Link>
          )}
          {ally.status === 'approved' && (
            <form action={setAllyVisibilityAction.bind(null, locale, ally.allyId, false)}>
              <SubmitButton
                label={legacy('hide')}
                variant="ghost"
                size="sm"
                icon={<EyeOff aria-hidden="true" />}
              />
            </form>
          )}
          {ally.status === 'hidden' && (
            <form action={setAllyVisibilityAction.bind(null, locale, ally.allyId, true)}>
              <SubmitButton
                label={legacy('show')}
                variant="ghost"
                size="sm"
                icon={<Eye aria-hidden="true" />}
              />
            </form>
          )}
          {(ally.status === 'approved' || ally.status === 'hidden') && (
            <ActionDialog
              triggerLabel={t('warn')}
              triggerVariant="ghost"
              title={legacy('warn')}
              description={t('warnDescription', {
                name: ally.displayName,
                limit: rules.ally.warningsBeforeRemoval,
              })}
              action={warnAllyAction.bind(null, locale, ally.allyId)}
              fields={[
                {
                  name: 'reason',
                  label: legacy('warnReason'),
                  type: 'textarea',
                  required: true,
                  minLength: 3,
                  maxLength: 1000,
                },
              ]}
              submitLabel={legacy('warnSubmit')}
              submitVariant="danger"
            />
          )}
        </span>
      ),
    },
  }));

  return (
    <>
      <PageHeader title={t('title')} description={t('description')}>
        <SectionTabs
          label={t('tabs')}
          tabs={[
            { href: '/admin/allies', label: t('directory') },
            {
              href: '/admin/allies/applications',
              label: t('applications'),
              count: counts.pendingApplications,
            },
          ]}
        />
      </PageHeader>
      <DataTable
        caption={t('directory')}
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
            exportHref="/api/panel/export/allies"
            filters={[
              {
                key: 'status',
                label: t('filters.status'),
                options: ALLY_STATUSES.map((s) => ({ value: s, label: statusT(s) })),
              },
              {
                key: 'type',
                label: t('filters.type'),
                options: ALLY_TYPES.map((type) => ({ value: type, label: types(type) })),
              },
              {
                key: 'published',
                label: t('filters.published'),
                options: [
                  { value: 'true', label: legacy('published') },
                  { value: 'false', label: legacy('unpublished') },
                ],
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
