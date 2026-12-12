import { setRequestLocale } from 'next-intl/server';
import { AllyTodayView } from '@/components/panel/ally-views/ally-today-view';
import type { Locale } from '@/domain/shared/types';
import { requireAdminAllyView } from '@/web/panel/admin-ally-view';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.today');

type Props = { params: Promise<{ locale: Locale; allyId: string }> };

/** «Hoy» de un aliado visto por el administrador: lo mismo que ve el aliado, en solo lectura. */
export default async function AdminAllyTodayPage({ params }: Props) {
  const { locale, allyId } = await params;
  setRequestLocale(locale);
  const { viewer } = await requireAdminAllyView(locale, allyId, 'today');

  return <AllyTodayView locale={locale} viewer={viewer} />;
}
