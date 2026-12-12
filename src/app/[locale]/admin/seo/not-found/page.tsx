import { CornerDownRight, EyeOff, RotateCcw, SearchX } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { NOT_FOUND_STATUSES, type NotFoundStatus } from '@/application/read-models/seo-admin';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { EmptyState } from '@/components/panel/empty-state';
import { dateTime, integer } from '@/components/panel/format';
import { PageHeader } from '@/components/panel/page-header';
import { RedirectDialog } from '@/components/seo/admin/redirect-dialog';
import { SeoTabs } from '@/components/seo/admin/seo-tabs';
import { Badge, type BadgeTone } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireSeoUser } from '@/web/seo/access';
import { redirectNotFoundAction, setNotFoundStatusAction } from '@/web/seo/actions';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['seo.nav.notFound', 'panel.nav.seo']);

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const SPEC = {
  sorts: ['hits', 'lastSeenAt', 'path'],
  defaultSort: 'hits',
  defaultDir: 'desc',
  filters: { status: [...NOT_FOUND_STATUSES] },
} as const;

const STATUS_TONES: Readonly<Record<NotFoundStatus, BadgeTone>> = {
  open: 'warning',
  ignored: 'neutral',
  redirected: 'success',
};

/**
 * Monitor de 404 (docs/API-CMS.md §5): rutas que no existen, ordenadas por visitas; ignorar, reabrir o crear una
 * redirección desde la ruta. Los sondeos de bots (`/wp-*`, `*.php`…) ya los descarta la API.
 */
export default async function SeoNotFoundPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireSeoUser(locale, '/admin/seo/not-found');
  const query = readTableQuery(await searchParams, SPEC);
  const t = await getTranslations('seo.admin.notFound');

  const header = (
    <PageHeader eyebrow={t('eyebrow')} title={t('title')} description={t('description')}>
      <SeoTabs user={user} />
    </PageHeader>
  );
  const { seo } = await getContainer();

  const status = query.filters['status'] as NotFoundStatus | undefined;
  const page = await seo.listNotFound({
    ...(query.q ? { q: query.q } : {}),
    ...(status ? { status } : {}),
    sort: `${query.dir === 'desc' ? '-' : ''}${query.sort}`,
    page: query.page,
    perPage: query.perPage,
  });

  const columns: DataTableColumn[] = [
    { id: 'path', header: t('columns.path'), sortKey: 'path', hideable: false },
    { id: 'hits', header: t('columns.hits'), sortKey: 'hits', firstDir: 'desc', align: 'end' },
    { id: 'referrer', header: t('columns.referrer') },
    { id: 'status', header: t('columns.status') },
    { id: 'lastSeenAt', header: t('columns.lastSeenAt'), sortKey: 'lastSeenAt', firstDir: 'desc' },
    {
      id: 'actions',
      header: t('columns.actions'),
      srOnlyHeader: true,
      hideable: false,
      align: 'end',
    },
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
        empty={
          <EmptyState
            compact
            icon={SearchX}
            title={status || query.q ? t('emptyFiltered') : t('empty')}
            description={t('emptyHint')}
          />
        }
        rows={page.items.map((entry) => ({
          id: entry.id,
          tone: entry.status === 'ignored' ? 'muted' : undefined,
          cells: {
            path: (
              <code className="block max-w-[22rem] truncate text-xs text-ink" title={entry.path}>
                {entry.path}
              </code>
            ),
            hits: <span className="font-semibold tabular-nums">{integer(entry.hits, locale)}</span>,
            referrer: (
              <span className="text-xs text-stone">{entry.referrerHost ?? t('direct')}</span>
            ),
            status: (
              <Badge tone={STATUS_TONES[entry.status]}>{t(`statuses.${entry.status}`)}</Badge>
            ),
            lastSeenAt: (
              <span className="text-xs whitespace-nowrap text-stone">
                {dateTime(entry.lastSeenAt, locale)}
              </span>
            ),
            actions: (
              <div className="flex justify-end gap-1">
                {entry.status !== 'redirected' && (
                  <RedirectDialog
                    action={redirectNotFoundAction}
                    initial={{ source: entry.path }}
                    extraFields={{ id: entry.id }}
                    sourceLocked
                    title={t('redirectTitle')}
                    description={t('redirectDescription')}
                    triggerLabel={t('redirect')}
                    triggerIcon={<CornerDownRight aria-hidden="true" />}
                    triggerVariant="ghost"
                  />
                )}
                {entry.status === 'open' && (
                  <form action={setNotFoundStatusAction.bind(null, locale, entry.id, 'ignored')}>
                    <Button type="submit" variant="ghost" size="sm">
                      <EyeOff aria-hidden="true" />
                      {t('ignore')}
                    </Button>
                  </form>
                )}
                {entry.status === 'ignored' && (
                  <form action={setNotFoundStatusAction.bind(null, locale, entry.id, 'open')}>
                    <Button type="submit" variant="ghost" size="sm">
                      <RotateCcw aria-hidden="true" />
                      {t('reopen')}
                    </Button>
                  </form>
                )}
              </div>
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
                options: NOT_FOUND_STATUSES.map((value) => ({
                  value,
                  label: t(`statuses.${value}`),
                })),
              },
            ]}
          />
        }
      />
    </>
  );
}
