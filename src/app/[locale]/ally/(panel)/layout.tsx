import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { ReactNode } from 'react';
import { PanelShell } from '@/components/panel/panel-shell';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { logoutAction } from '@/web/actions/auth';
import { allyBadges, sidebarCollapsed } from '@/web/panel/shell-data';
import { getSessionUser } from '@/web/session';
import { profilePath } from '@/web/site';
import '@/components/panel/panel.css';

/**
 * Título del área en la pestaña («Panel del aliado · ChefConnectMX»), para no confundirla con el sitio público. Cada
 * pantalla pone el suyo (`panelMetadata`) y esta plantilla lo completa: «Hoy · Panel del aliado · ChefConnectMX».
 */
export async function generateMetadata({
  params,
}: {
  params: Promise<{ locale: string }>;
}): Promise<Metadata> {
  const { locale } = (await params) as { locale: Locale };
  const t = await getTranslations({ locale, namespace: 'panel.shell.area' });
  const meta = await getTranslations({ locale, namespace: 'meta' });
  return {
    title: { default: t('ally'), template: `%s · ${t('ally')} · ${meta('siteName')}` },
    robots: { index: false, follow: false },
  };
}

/**
 * Marco del panel del aliado (Hoy · Solicitudes · Calendario · Menú · Ganancias · Reseñas · Perfil · Ayuda). Cada
 * pantalla verifica además la sesión y el rol por su cuenta; sin sesión de aliado se muestra la página sin marco (la
 * propia página redirige).
 */
export default async function AllyPanelLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = (await params) as { locale: Locale };
  setRequestLocale(locale);
  const user = await getSessionUser();
  if (!user || user.role !== 'ally') return <>{children}</>;

  const t = await getTranslations('panel.command');
  const { studio } = await getContainer();
  const [badges, collapsed, view] = await Promise.all([
    allyBadges(user),
    sidebarCollapsed(),
    studio.getByUserId(user.id).catch(() => null),
  ]);
  const published = view && view.publishedAt !== null && view.status === 'approved';

  return (
    <PanelShell
      area="ally"
      role={user.role}
      user={{ name: view?.displayName ?? user.fullName, email: user.email }}
      badges={badges}
      collapsed={collapsed}
      publicProfileHref={published ? profilePath(view.type, view.slug, locale) : null}
      actions={[
        { key: 'newPackage', label: t('quick.newPackage'), href: '/ally/packages/new' },
        { key: 'newDish', label: t('quick.newDish'), href: '/ally/dishes' },
        { key: 'block', label: t('quick.blockDates'), href: '/ally/availability' },
        { key: 'photos', label: t('quick.photos'), href: '/ally/photos' },
        { key: 'export', label: t('quick.exportEarnings'), href: '/ally/earnings' },
      ]}
      logout={logoutAction.bind(null, locale)}
    >
      {children}
    </PanelShell>
  );
}
