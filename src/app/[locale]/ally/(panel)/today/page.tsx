import { setRequestLocale } from 'next-intl/server';
import { AllyTodayView } from '@/components/panel/ally-views/ally-today-view';
import { SELF } from '@/components/panel/ally-views/viewer';
import type { Locale } from '@/domain/shared/types';
import { requireStudio } from '@/web/panel/ally-studio';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata('panel.nav.today');

/**
 * «Hoy» (pantalla de inicio del aliado): solicitudes por vencer con cuenta regresiva y botones para responder,
 * próximos eventos confirmados, reservas esperando el pago y las tareas pendientes del perfil. La misma pantalla, en
 * solo lectura, la ve el administrador en `/admin/allies/<allyId>/today`.
 */
export default async function AllyTodayPage({ params }: { params: Promise<{ locale: Locale }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  await requireStudio(locale, '/ally/today');

  return <AllyTodayView locale={locale} viewer={SELF} />;
}
