import { FileWarning } from 'lucide-react';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { EmptyState } from '@/components/panel/empty-state';
import { PageHeader } from '@/components/panel/page-header';
import { SeoTabs } from '@/components/seo/admin/seo-tabs';
import { SettingsForm } from '@/components/seo/admin/settings-form';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { requireSeoUser } from '@/web/seo/access';
import type { SharePreviewImage } from '@/web/seo/form';
import { mediaUrl, siteUrl } from '@/web/site';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['seo.nav.settings', 'panel.nav.seo']);

type Props = { params: Promise<{ locale: Locale }> };

/** Ajustes SEO del sitio (solo `admin`). */
export default async function SeoSettingsPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireSeoUser(locale, '/admin/seo/settings', { adminOnly: true });
  const t = await getTranslations('seo.admin.settings');

  const header = (
    <PageHeader eyebrow={t('eyebrow')} title={t('title')} description={t('description')}>
      <SeoTabs user={user} />
    </PageHeader>
  );
  const { seo } = await getContainer();
  const result = await seo.settings().catch(() => null);
  if (!result || !result.ok) {
    return (
      <>
        {header}
        <EmptyState icon={FileWarning} title={t('loadFailed')} />
      </>
    );
  }
  const settings = result.value;

  const preview = async (mediaId: string | null): Promise<SharePreviewImage | null> => {
    if (!mediaId) return null;
    const info = await seo.mediaInfo(mediaId).catch(() => null);
    const raw = info ? mediaUrl(info.path) : null;
    if (!info || !raw) return null;
    const url = /^https?:/i.test(raw) ? raw : `${siteUrl()}${raw}`;
    return { mediaId, url, width: info.width, height: info.height, sizeBytes: info.sizeBytes };
  };
  const [defaultOg, logo] = await Promise.all([
    preview(settings.defaultOgImageMediaId),
    preview(settings.organization.logoMediaId),
  ]);

  return (
    <>
      {header}
      <SettingsForm initial={settings} images={{ defaultOg, logo }} siteUrl={siteUrl()} />
    </>
  );
}
