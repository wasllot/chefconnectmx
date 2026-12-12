import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import type { ReactNode } from 'react';
import type { PaletteAction } from '@/components/panel/command-palette';
import { PanelIntlProvider } from '@/components/panel/panel-intl-provider';
import { PanelShell } from '@/components/panel/panel-shell';
import type { Locale } from '@/domain/shared/types';
import { logoutAction } from '@/web/actions/auth';
import { adminBadges, sidebarCollapsed } from '@/web/panel/shell-data';
import { getSessionUser } from '@/web/session';
import '@/components/panel/panel.css';

/**
 * Título del área en la pestaña («Administración · ChefConnectMX»), para no confundirla con el sitio público. Cada pantalla
 * pone el suyo (`panelMetadata`) y esta plantilla lo completa: «Reservas · Administración · ChefConnectMX».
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
    title: { default: t('admin'), template: `%s · ${t('admin')} · ${meta('siteName')}` },
    robots: { index: false, follow: false },
  };
}

/**
 * Marco del panel de administración (también de Contenido, Medios y SEO, que usa el rol `editor`). Cada pantalla
 * verifica además la sesión y el rol por su cuenta; aquí solo se decide si se dibuja el marco.
 */
export default async function AdminLayout({
  children,
  params,
}: {
  children: ReactNode;
  params: Promise<{ locale: string }>;
}) {
  const { locale } = (await params) as { locale: Locale };
  setRequestLocale(locale);
  const user = await getSessionUser();
  // Los textos de los paneles (el diseño raíz solo manda los del sitio público).
  if (!user || (user.role !== 'admin' && user.role !== 'editor')) {
    return <PanelIntlProvider>{children}</PanelIntlProvider>;
  }

  const t = await getTranslations('panel.command');
  const [badges, collapsed] = await Promise.all([adminBadges(user), sidebarCollapsed()]);
  const quick: ReadonlyArray<
    readonly ['applications' | 'payouts' | 'refunds' | 'exports', string]
  > = [
    ['applications', '/admin/allies/applications'],
    ['payouts', '/admin/payouts'],
    ['refunds', '/admin/money'],
    ['exports', '/admin/money/exports'],
  ];
  const actions: PaletteAction[] =
    user.role === 'admin'
      ? quick.map(([key, href]) => ({ key, href, label: t(`quick.${key}`) }))
      : [];

  return (
    <PanelIntlProvider>
      <PanelShell
        area="admin"
        role={user.role}
        user={{ name: user.fullName, email: user.email }}
        badges={badges}
        collapsed={collapsed}
        actions={actions}
        logout={logoutAction.bind(null, locale)}
      >
        {children}
      </PanelShell>
    </PanelIntlProvider>
  );
}
