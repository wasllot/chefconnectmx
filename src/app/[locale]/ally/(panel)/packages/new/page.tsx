import { getTranslations, setRequestLocale } from 'next-intl/server';
import { EMPTY_PACKAGE, PackageEditor } from '@/components/package-editor';
import { guidelineHint } from '@/components/package-guideline';
import { AllyTabs } from '@/components/panel/ally-tabs';
import { PageHeader } from '@/components/panel/page-header';
import { standardInclusions } from '@/domain/catalog/package-inclusions';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.newPackage', 'panel.nav.menu']);

export default async function NewPackagePage({ params }: { params: Promise<{ locale: Locale }> }) {
  const { locale } = await params;
  setRequestLocale(locale);
  const user = await requireUser(locale, '/ally/packages/new', ['ally']);
  const { studio, rules } = await getContainer();
  const view = await studio.getByUserId(user.id);
  if (!view || view.status === 'pending' || view.status === 'rejected' || view.status === 'removed')
    redirect({ href: '/ally/apply', locale });
  if (view.packages.length >= rules.packages.max) redirect({ href: '/ally/packages', locale });

  const t = await getTranslations('studio.packages');
  return (
    <>
      <PageHeader title={t('new')} description={t('intro')}>
        <AllyTabs section="menu" />
      </PageHeader>
      <PackageEditor
        packageId={null}
        initial={{ ...EMPTY_PACKAGE, inclusions: standardInclusions(view.type) }}
        dishes={view.dishes.map((d) => ({
          id: d.id,
          name: pickLocalized(d.name, locale),
          category: d.category,
        }))}
        bookedNote={false}
        guideline={await guidelineHint(view.guidelines, locale)}
      />
    </>
  );
}
