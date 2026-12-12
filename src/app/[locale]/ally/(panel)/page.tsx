import { setRequestLocale } from 'next-intl/server';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';

/** `/ally` lleva a «Hoy», la pantalla de inicio del panel del aliado. */
export default async function AllyPanelIndex({ params }: { params: Promise<{ locale: Locale }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  redirect({ href: '/ally/today', locale });
}
