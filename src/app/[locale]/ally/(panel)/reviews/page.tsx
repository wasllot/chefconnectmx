import { setRequestLocale } from 'next-intl/server';
import { AllyReviewsView } from '@/components/panel/ally-views/ally-reviews-view';
import { SELF } from '@/components/panel/ally-views/viewer';
import type { Locale } from '@/domain/shared/types';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';
import type { SearchParams } from '@/web/panel/table-query';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.reviews');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

/**
 * Reseñas y desempeño (A-08): calificación con su distribución, aceptación y tiempo de respuesta comparados con
 * aliados del mismo tipo, motivos de rechazo y todas las reseñas (también las que el equipo ocultó).
 */
export default async function AllyReviewsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireStudio(locale, '/ally/reviews');

  return <AllyReviewsView locale={locale} viewer={SELF} query={await searchParams} />;
}
