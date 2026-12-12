import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { ReactNode } from 'react';
import { AllyReadOnlyBar } from '@/components/panel/ally-views/read-only-bar';
import { isLocale, type Locale } from '@/domain/shared/types';
import { adminAllySummary } from '@/web/panel/admin-ally-view';
import { requireUser } from '@/web/session';

type Params = Promise<{ locale: string; allyId: string }>;

/**
 * Título de la pestaña con el nombre del aliado: cada pantalla pone el suyo (`panelMetadata`) y esta plantilla lo completa:
 * «Hoy · Mariana Ortega · Administración · ChefConnectMX». Sin sesión de administrador (o si el aliado no existe) queda la
 * plantilla de administración.
 */
export async function generateMetadata({ params }: { params: Params }): Promise<Metadata> {
  const { locale, allyId } = await params;
  const summary = await adminAllySummary(allyId).catch(() => null);
  if (!summary || !isLocale(locale)) return {};
  const area = await getTranslations({ locale, namespace: 'panel.shell.area' });
  const meta = await getTranslations({ locale, namespace: 'meta' });
  return {
    title: {
      default: summary.displayName,
      template: `%s · ${summary.displayName} · ${area('admin')} · ${meta('siteName')}`,
    },
    robots: { index: false, follow: false },
  };
}

/**
 * Vista de solo lectura del administrador sobre el panel de un aliado (`/admin/allies/<allyId>/{today,calendar,earnings,
 * reviews}`): la barra «Viendo el panel de … · solo lectura · volver» y las pestañas, sobre las mismas pantallas que ve el
 * aliado. Cada pantalla vuelve a verificar la sesión y el rol; la API decide el permiso con `?allyId=`.
 */
export default async function AdminAllyViewLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Params;
}) {
  const { locale, allyId } = (await params) as { locale: Locale; allyId: string };
  setRequestLocale(locale);
  await requireUser(locale, `/admin/allies/${allyId}`, ['admin']);
  const summary = await adminAllySummary(allyId);
  if (!summary) notFound();

  return (
    <>
      <AllyReadOnlyBar summary={summary} />
      {children}
    </>
  );
}
