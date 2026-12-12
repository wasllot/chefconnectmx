import { setRequestLocale } from 'next-intl/server';
import { AllyEarningsView } from '@/components/panel/ally-views/ally-earnings-view';
import { SELF } from '@/components/panel/ally-views/viewer';
import type { Locale } from '@/domain/shared/types';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';
import type { SearchParams } from '@/web/panel/table-query';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.earnings');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

/**
 * Ganancias (A-03): estado de cuenta por reserva (total, comisión, neto, estado del pago y fecha estimada = fin del
 * servicio + plazo de liquidación), cargos pendientes por cancelaciones, pagos recibidos y descarga en CSV.
 */
export default async function AllyEarningsPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const { view } = await requireStudio(locale, '/ally/earnings');

  return (
    <AllyEarningsView
      locale={locale}
      viewer={SELF}
      query={await searchParams}
      published={view.publishedAt !== null}
    />
  );
}
