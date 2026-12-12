import { setRequestLocale } from 'next-intl/server';
import { AllyCalendarView } from '@/components/panel/ally-views/ally-calendar-view';
import { SELF } from '@/components/panel/ally-views/viewer';
import type { Locale } from '@/domain/shared/types';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';
import type { SearchParams } from '@/web/panel/table-query';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.calendar');

type Props = { params: Promise<{ locale: Locale }>; searchParams: Promise<SearchParams> };

/**
 * Calendario del aliado: sus reservas (solicitadas, por pagar, confirmadas y realizadas), su horario semanal y las
 * fechas bloqueadas, en una vista mensual, semanal o de lista. La disponibilidad se edita en su pantalla.
 */
export default async function AllyCalendarPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireStudio(locale, '/ally/calendar');

  return <AllyCalendarView locale={locale} viewer={SELF} query={await searchParams} />;
}
