import { setRequestLocale } from 'next-intl/server';
import { AllyCalendarView } from '@/components/panel/ally-views/ally-calendar-view';
import type { Locale } from '@/domain/shared/types';
import { requireAdminAllyView } from '@/web/panel/admin-ally-view';
import { panelMetadata } from '@/web/panel/page-metadata';
import type { SearchParams } from '@/web/panel/table-query';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.calendar');

type Props = {
  params: Promise<{ locale: Locale; allyId: string }>;
  searchParams: Promise<SearchParams>;
};

/** Calendario de un aliado visto por el administrador (solo lectura: sin editar la disponibilidad). */
export default async function AdminAllyCalendarPage({ params, searchParams }: Props) {
  const { locale, allyId } = await params;
  setRequestLocale(locale);
  const { viewer } = await requireAdminAllyView(locale, allyId, 'calendar');

  return <AllyCalendarView locale={locale} viewer={viewer} query={await searchParams} />;
}
