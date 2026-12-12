import { Download, PencilLine, Plus, Power, PowerOff, Signpost, Trash2 } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { REDIRECT_ORIGINS, type RedirectOrigin } from '@/application/read-models/seo-admin';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { EmptyState } from '@/components/panel/empty-state';
import { dateOnly, integer } from '@/components/panel/format';
import { ActionDialog } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { RedirectDialog } from '@/components/seo/admin/redirect-dialog';
import { ImportRedirectsDialog, RedirectTester } from '@/components/seo/admin/redirect-tools';
import { SeoTabs } from '@/components/seo/admin/seo-tabs';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireSeoUser } from '@/web/seo/access';
import { deleteRedirectAction, saveRedirectAction, toggleRedirectAction } from '@/web/seo/actions';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['seo.nav.redirects', 'panel.nav.seo']);

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const SPEC = {
  sorts: ['createdAt'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: { origin: [...REDIRECT_ORIGINS], active: ['1', '0'] },
} as const;

/**
 * Redirecciones (docs/API-CMS.md §5): tabla con búsqueda y filtros; crear, editar, desactivar y borrar; tipos exacta,
 * prefijo y expresión regular con 301/302/307/308/410/451; importar y exportar CSV y probador de URL. El `proxy.ts` las
 * aplica sin redeploy (con una caché de menos de un minuto).
 */
export default async function SeoRedirectsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireSeoUser(locale, '/admin/seo/redirects');
  const query = readTableQuery(await searchParams, SPEC);
  const t = await getTranslations('seo.admin.redirects');

  const { seo } = await getContainer();
  const header = (
    <PageHeader
      eyebrow={t('eyebrow')}
      title={t('title')}
      description={t('description')}
      actions={
        <>
          <Button asChild variant="ghost" size="sm">
            <a href="/api/seo/redirects/export" download>
              <Download aria-hidden="true" />
              {t('export')}
            </a>
          </Button>
          <ImportRedirectsDialog />
          <RedirectDialog
            action={saveRedirectAction}
            title={t('createTitle')}
            description={t('createDescription')}
            triggerLabel={t('create')}
            triggerIcon={<Plus aria-hidden="true" />}
            triggerVariant="primary"
          />
        </>
      }
    >
      <SeoTabs user={user} />
    </PageHeader>
  );

  const origin = query.filters['origin'] as RedirectOrigin | undefined;
  const active = query.filters['active'];
  const page = await seo.listRedirects({
    ...(query.q ? { q: query.q } : {}),
    ...(origin ? { origin } : {}),
    ...(active ? { active: active === '1' } : {}),
    page: query.page,
    perPage: query.perPage,
  });

  const columns: DataTableColumn[] = [
    { id: 'source', header: t('columns.source'), hideable: false },
    { id: 'target', header: t('columns.target') },
    { id: 'status', header: t('columns.status') },
    { id: 'origin', header: t('columns.origin') },
    { id: 'hits', header: t('columns.hits'), align: 'end' },
    { id: 'updatedAt', header: t('columns.updatedAt') },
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

      <div className="mb-6">
        <RedirectTester />
      </div>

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
            icon={Signpost}
            title={query.q || origin || active ? t('emptyFiltered') : t('empty')}
            description={t('emptyHint')}
          />
        }
        rows={page.items.map((redirect) => ({
          id: redirect.id,
          tone: redirect.isActive ? undefined : 'muted',
          cells: {
            source: (
              <div className="max-w-[18rem]">
                <code className="block truncate text-xs text-ink" title={redirect.source}>
                  {redirect.source}
                </code>
                <span className="text-[0.6875rem] text-stone">
                  {t(`matchTypes.${redirect.matchType}`)}
                </span>
                {redirect.note && (
                  <p className="truncate text-[0.6875rem] text-stone" title={redirect.note}>
                    {redirect.note}
                  </p>
                )}
              </div>
            ),
            target: (
              <code
                className="block max-w-[18rem] truncate text-xs text-ink"
                title={redirect.target}
              >
                {redirect.target || '∅'}
              </code>
            ),
            status: (
              <div className="flex flex-wrap gap-1">
                <Badge tone={redirect.statusCode >= 400 ? 'danger' : 'gold'}>
                  {redirect.statusCode}
                </Badge>
                {!redirect.isActive && <Badge tone="neutral">{t('inactive')}</Badge>}
                {redirect.preserveQuery && redirect.statusCode < 400 && (
                  <Badge tone="info">?q</Badge>
                )}
              </div>
            ),
            origin: (
              <span className="text-xs whitespace-nowrap text-stone">
                {t(`origins.${redirect.origin}`)}
              </span>
            ),
            hits: integer(redirect.hits, locale),
            updatedAt: (
              <span className="whitespace-nowrap text-stone">
                {dateOnly(redirect.updatedAt, locale)}
              </span>
            ),
            actions: (
              <div className="flex justify-end gap-1">
                <RedirectDialog
                  action={saveRedirectAction}
                  initial={{
                    id: redirect.id,
                    source: redirect.source,
                    target: redirect.target,
                    statusCode: redirect.statusCode,
                    matchType: redirect.matchType,
                    preserveQuery: redirect.preserveQuery,
                    isActive: redirect.isActive,
                    note: redirect.note ?? '',
                  }}
                  title={t('editTitle')}
                  triggerLabel={t('edit')}
                  triggerIcon={<PencilLine aria-hidden="true" />}
                  triggerVariant="ghost"
                />
                <form
                  action={toggleRedirectAction.bind(null, locale, redirect.id, !redirect.isActive)}
                >
                  <Button type="submit" variant="ghost" size="sm">
                    {redirect.isActive ? (
                      <PowerOff aria-hidden="true" />
                    ) : (
                      <Power aria-hidden="true" />
                    )}
                    {redirect.isActive ? t('deactivate') : t('activate')}
                  </Button>
                </form>
                <ActionDialog
                  triggerLabel={t('delete')}
                  triggerVariant="ghost"
                  triggerIcon={<Trash2 aria-hidden="true" />}
                  title={t('deleteTitle')}
                  description={t('deleteDescription', { source: redirect.source })}
                  action={deleteRedirectAction.bind(null, locale, redirect.id)}
                  submitLabel={t('delete')}
                  submitVariant="danger"
                />
              </div>
            ),
          },
        }))}
        toolbar={
          <TableToolbar
            searchLabel={t('search')}
            filters={[
              {
                key: 'origin',
                label: t('columns.origin'),
                options: REDIRECT_ORIGINS.map((value) => ({ value, label: t(`origins.${value}`) })),
              },
              {
                key: 'active',
                label: t('filterActive'),
                options: [
                  { value: '1', label: t('activeOnly') },
                  { value: '0', label: t('inactiveOnly') },
                ],
              },
            ]}
          />
        }
      />
    </>
  );
}
