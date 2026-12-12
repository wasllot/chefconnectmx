import { setRequestLocale } from 'next-intl/server';
import { AllyReviewsView } from '@/components/panel/ally-views/ally-reviews-view';
import type { Locale } from '@/domain/shared/types';
import { requireAdminAllyView } from '@/web/panel/admin-ally-view';
import { panelMetadata } from '@/web/panel/page-metadata';
import type { SearchParams } from '@/web/panel/table-query';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.reviews');

type Props = {
  params: Promise<{ locale: Locale; allyId: string }>;
  searchParams: Promise<SearchParams>;
};

/** Reseñas y desempeño de un aliado vistos por el administrador (solo lectura). */
export default async function AdminAllyReviewsPage({ params, searchParams }: Props) {
  const { locale, allyId } = await params;
  setRequestLocale(locale);
  const { viewer } = await requireAdminAllyView(locale, allyId, 'reviews');

  return <AllyReviewsView locale={locale} viewer={viewer} query={await searchParams} />;
}
