import { getTranslations } from 'next-intl/server';
import { SectionTabs, type SectionTab } from '@/components/panel/section-tabs';
import type { SessionUser } from '@/application/ports/identity';

/** Pestañas del panel SEO. Plantillas y ajustes solo aparecen para `admin` (la API tampoco se los da a un editor). */
export async function SeoTabs({ user }: { user: SessionUser }) {
  const t = await getTranslations('seo.nav');
  const tabs: SectionTab[] = [
    { href: '/admin/seo', label: t('overview') },
    { href: '/admin/seo/entities', label: t('entities'), prefix: true },
    { href: '/admin/seo/redirects', label: t('redirects') },
    { href: '/admin/seo/not-found', label: t('notFound') },
    ...(user.role === 'admin'
      ? [
          { href: '/admin/seo/templates', label: t('templates') },
          { href: '/admin/seo/settings', label: t('settings') },
        ]
      : []),
  ];
  return <SectionTabs tabs={tabs} label={t('label')} />;
}
