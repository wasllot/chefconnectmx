import { ExternalLink, ImageIcon, PanelsTopLeft } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import {
  CMS_PAGE_STATUSES,
  CMS_TEMPLATES,
  type CmsPageRow,
  type CmsPageStatus,
  type CmsTemplate,
} from '@/application/read-models/cms';
import { STATUS_TONES } from '@/components/cms/editor/status';
import {
  CreatePageButton,
  StarterButton,
  TranslateButton,
} from '@/components/cms/pages/page-actions';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { EmptyState } from '@/components/panel/empty-state';
import { dateOnly } from '@/components/panel/format';
import { PageHeader, SectionTitle } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { LOCALES, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { publicPath } from '@/web/cms/paths';
import { STARTER_KEYS, STARTER_PATHS } from '@/web/cms/starter/keys';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.content');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const SPEC = {
  sorts: ['updatedAt', 'title', 'path', 'publishedAt'],
  defaultSort: 'updatedAt',
  defaultDir: 'desc',
  filters: {
    status: [...CMS_PAGE_STATUSES],
    locale: [...LOCALES],
    template: [...CMS_TEMPLATES],
  },
} as const;

/**
 * Contenido › Páginas: las páginas del builder con búsqueda, filtros por estado, idioma y plantilla, orden y paginación en
 * la URL; crear página, traducir y abrir el editor. Abajo, las páginas del sitio en código que se pueden pasar al CMS
 * («Crear desde el diseño actual»).
 */
export default async function CmsPagesPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/cms', ['admin', 'editor']);
  const t = await getTranslations('cms.pages');
  const query = readTableQuery(await searchParams, SPEC);
  const { cms } = await getContainer();

  const header = (
    <PageHeader
      title={t('title')}
      description={t('description')}
      actions={
        <>
          <Button asChild variant="secondary">
            <Link href="/admin/cms/globals">
              <PanelsTopLeft />
              {t('globals')}
            </Link>
          </Button>
          <Button asChild variant="secondary">
            <Link href="/admin/media">
              <ImageIcon />
              {t('media')}
            </Link>
          </Button>
          <CreatePageButton />
        </>
      }
    />
  );

  const [list, systemPages] = await Promise.all([
    cms.listPages({
      ...(query.q ? { q: query.q } : {}),
      ...(query.filters['status'] ? { status: query.filters['status'] as CmsPageStatus } : {}),
      ...(query.filters['locale'] ? { locale: query.filters['locale'] as Locale } : {}),
      ...(query.filters['template'] ? { template: query.filters['template'] as CmsTemplate } : {}),
      sort: query.sort,
      dir: query.dir,
      page: query.page,
      perPage: query.perPage,
    }),
    cms.listPages({ perPage: 100, sort: 'path', dir: 'asc' }),
  ]);

  const columns: DataTableColumn[] = [
    { id: 'title', header: t('columns.title'), sortKey: 'title', hideable: false },
    { id: 'locale', header: t('columns.locale') },
    { id: 'status', header: t('columns.status') },
    { id: 'template', header: t('columns.template') },
    { id: 'translations', header: t('columns.translations') },
    { id: 'updatedAt', header: t('columns.updatedAt'), sortKey: 'updatedAt', firstDir: 'desc' },
    {
      id: 'actions',
      header: t('columns.actions'),
      srOnlyHeader: true,
      hideable: false,
      align: 'end',
    },
  ];

  const translationsCell = (page: CmsPageRow) => (
    <span className="flex flex-wrap items-center gap-1.5">
      {LOCALES.filter((l) => l !== page.locale).map((other) => {
        const existing = page.translations.find((tr) => tr.locale === other);
        return existing ? (
          <Link key={other} href={`/admin/cms/${existing.pageId}`}>
            <Badge tone={STATUS_TONES[existing.status]}>
              {other.toUpperCase()} · {t(`status.${existing.status}`)}
            </Badge>
          </Link>
        ) : (
          <span key={other} className="flex items-center gap-1">
            <Badge tone="warning">{t('missing', { locale: other.toUpperCase() })}</Badge>
            <TranslateButton pageId={page.id} target={other} />
          </span>
        );
      })}
    </span>
  );

  const inCms = new Map(systemPages.items.map((page) => [`${page.locale}:${page.path}`, page]));

  return (
    <>
      {header}
      <DataTable
        caption={t('title')}
        columns={columns}
        total={list.total}
        page={query.page}
        perPage={query.perPage}
        sort={query.sort}
        dir={query.dir}
        empty={<EmptyState title={t('empty.title')} description={t('empty.description')} compact />}
        rows={list.items.map((page) => ({
          id: page.id,
          cells: {
            title: (
              <span className="block min-w-48">
                <Link
                  href={`/admin/cms/${page.id}`}
                  className="font-medium text-ink underline-offset-4 hover:underline"
                >
                  {page.title}
                </Link>
                <span className="block font-mono text-xs text-stone">{page.publicPath}</span>
              </span>
            ),
            locale: <Badge tone="gold">{page.locale.toUpperCase()}</Badge>,
            status: (
              <span className="flex flex-wrap gap-1">
                <Badge tone={STATUS_TONES[page.status]} dot>
                  {t(`status.${page.status}`)}
                </Badge>
                {page.status !== 'draft' && page.hasUnpublishedChanges && (
                  <Badge tone="warning">{t('unpublishedChanges')}</Badge>
                )}
              </span>
            ),
            template: <span className="text-stone">{t(`template.${page.template}`)}</span>,
            translations: translationsCell(page),
            updatedAt: (
              <span className="whitespace-nowrap text-stone">
                {dateOnly(new Date(page.updatedAt), locale)}
              </span>
            ),
            actions: (
              <span className="flex justify-end gap-1">
                <Button asChild size="sm" variant="secondary">
                  <Link href={`/admin/cms/${page.id}`}>{t('edit')}</Link>
                </Button>
                {page.status === 'published' && (
                  <Button asChild size="sm" variant="ghost">
                    <a href={page.publicPath} target="_blank" rel="noopener noreferrer">
                      <ExternalLink />
                      {t('view')}
                    </a>
                  </Button>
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
                label: t('filters.status'),
                options: CMS_PAGE_STATUSES.map((value) => ({ value, label: t(`status.${value}`) })),
              },
              {
                key: 'locale',
                label: t('filters.locale'),
                options: LOCALES.map((value) => ({ value, label: t(`locale.${value}`) })),
              },
              {
                key: 'template',
                label: t('filters.template'),
                options: CMS_TEMPLATES.map((value) => ({ value, label: t(`template.${value}`) })),
              },
            ]}
          />
        }
      />

      <section className="mt-10" aria-labelledby="code-pages">
        <SectionTitle id="code-pages" title={t('code.title')} description={t('code.description')} />
        <Card>
          <CardContent className="p-0">
            <ul className="divide-y divide-line">
              {STARTER_KEYS.map((key) => (
                <li
                  key={key}
                  className="flex flex-wrap items-center justify-between gap-3 px-4 py-3"
                >
                  <span>
                    <span className="block font-medium text-ink">{t(`code.${key}`)}</span>
                    <span className="font-mono text-xs text-stone">{STARTER_PATHS[key]}</span>
                  </span>
                  <span className="flex flex-wrap items-center gap-2">
                    {LOCALES.map((lang) => {
                      const existing = inCms.get(`${lang}:${STARTER_PATHS[key]}`);
                      return existing ? (
                        <Button key={lang} asChild size="sm" variant="ghost">
                          <Link href={`/admin/cms/${existing.id}`}>
                            <Badge tone={STATUS_TONES[existing.status]}>{lang.toUpperCase()}</Badge>
                            {t('code.inCms')} · {t('code.open')}
                          </Link>
                        </Button>
                      ) : (
                        <span key={lang} className="flex items-center gap-1.5">
                          <Badge tone="gold">{lang.toUpperCase()}</Badge>
                          <StarterButton starter={key} locale={lang} />
                        </span>
                      );
                    })}
                    <a
                      href={publicPath(locale, STARTER_PATHS[key])}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="text-xs text-brand-700 underline-offset-4 hover:underline"
                    >
                      {t('view')}
                    </a>
                  </span>
                </li>
              ))}
            </ul>
          </CardContent>
        </Card>
      </section>
    </>
  );
}
