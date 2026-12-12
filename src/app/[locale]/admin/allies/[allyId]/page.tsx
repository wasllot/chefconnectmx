import { setRequestLocale } from 'next-intl/server';
import { sectionHref } from '@/components/panel/ally-views/viewer';
import type { Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { requireAdminAllyView } from '@/web/panel/admin-ally-view';

/** `/admin/allies/<allyId>` lleva a «Hoy» del panel de ese aliado (solo lectura). */
export default async function AdminAllyViewIndex({
  params,
}: {
  params: Promise<{ locale: Locale; allyId: string }>;
}) {
  const { locale, allyId } = await params;
  setRequestLocale(locale);
  const { viewer } = await requireAdminAllyView(locale, allyId, 'today');
  redirect({ href: sectionHref(viewer, 'today'), locale });
}
