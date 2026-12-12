import { Eye, EyeOff } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { StarRating } from '@/components/star-rating';
import { DataTable, type DataTableColumn } from '@/components/panel/data-table/data-table';
import { TableToolbar } from '@/components/panel/data-table/toolbar';
import { dateTime } from '@/components/panel/format';
import { SubmitButton } from '@/components/panel/forms/action-dialog';
import { PageHeader } from '@/components/panel/page-header';
import { Badge } from '@/components/ui/badge';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { moderateReviewAction } from '@/web/actions/admin';
import { readTableQuery, type SearchParams } from '@/web/panel/table-query';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.reviews');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

const SPEC = {
  sorts: ['createdAt', 'rating'],
  defaultSort: 'createdAt',
  defaultDir: 'desc',
  filters: { visible: ['true', 'false'], rating: ['1', '2', '3', '4', '5'], allyId: 'uuid' },
} as const;

/** Reseñas: moderación (ocultar o mostrar) con búsqueda y filtros por calificación y visibilidad. */
export default async function AdminReviewsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireUser(locale, '/admin/reviews', ['admin']);
  const query = readTableQuery(await searchParams, SPEC);

  const t = await getTranslations('panel.reviews');
  const legacy = await getTranslations('admin.reviews');
  const { panels } = await getContainer();
  const page = await panels.table('reviews', query);

  const columns: DataTableColumn[] = [
    {
      id: 'rating',
      header: t('columns.rating'),
      sortKey: 'rating',
      firstDir: 'desc',
      hideable: false,
    },
    { id: 'comment', header: t('columns.comment') },
    { id: 'ally', header: t('columns.ally') },
    { id: 'reviewer', header: t('columns.reviewer') },
    { id: 'folio', header: t('columns.folio') },
    { id: 'createdAt', header: t('columns.createdAt'), sortKey: 'createdAt', firstDir: 'desc' },
    { id: 'visible', header: t('columns.visible') },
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
      <PageHeader title={legacy('title')} description={t('description')} />
      <DataTable
        caption={legacy('title')}
        columns={columns}
        total={page.total}
        page={query.page}
        perPage={query.perPage}
        sort={query.sort}
        dir={query.dir}
        rows={page.items.map((review) => ({
          id: review.id,
          tone: review.visible ? undefined : ('muted' as const),
          cells: {
            rating: <StarRating value={review.rating} label={`${review.rating}/5`} />,
            comment: (
              <span className="block max-w-96 text-sm leading-snug text-ink">
                {review.comment ?? <span className="text-stone">{t('noComment')}</span>}
              </span>
            ),
            ally: <span className="whitespace-nowrap">{review.allyName}</span>,
            reviewer: <span className="whitespace-nowrap">{review.reviewerName}</span>,
            folio: review.folio ? (
              <Link
                href={`/admin/bookings/${review.folio}`}
                className="font-medium whitespace-nowrap text-brand-700 hover:underline"
              >
                {review.folio}
              </Link>
            ) : (
              '—'
            ),
            createdAt: (
              <span className="whitespace-nowrap text-stone">
                {dateTime(review.createdAt, locale)}
              </span>
            ),
            visible: review.visible ? (
              <Badge tone="success" dot>
                {t('visible')}
              </Badge>
            ) : (
              <Badge dot>{legacy('hidden')}</Badge>
            ),
            actions: (
              <form action={moderateReviewAction.bind(null, locale, review.id, !review.visible)}>
                <SubmitButton
                  label={review.visible ? legacy('hide') : legacy('show')}
                  variant="ghost"
                  size="sm"
                  icon={review.visible ? <EyeOff aria-hidden="true" /> : <Eye aria-hidden="true" />}
                />
              </form>
            ),
          },
        }))}
        toolbar={
          <TableToolbar
            searchLabel={t('search')}
            exportHref="/api/panel/export/reviews"
            filters={[
              {
                key: 'rating',
                label: t('columns.rating'),
                options: ['5', '4', '3', '2', '1'].map((r) => ({
                  value: r,
                  label: t('stars', { count: Number(r) }),
                })),
              },
              {
                key: 'visible',
                label: t('columns.visible'),
                options: [
                  { value: 'true', label: t('visible') },
                  { value: 'false', label: legacy('hidden') },
                ],
              },
            ]}
          />
        }
      />
    </>
  );
}
