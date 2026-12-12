import { getTranslations, setRequestLocale } from 'next-intl/server';
import { notFound } from 'next/navigation';
import { PackageEditor, type PackageEditorInitial } from '@/components/package-editor';
import { guidelineHint } from '@/components/package-guideline';
import { AllyTabs } from '@/components/panel/ally-tabs';
import { PageHeader } from '@/components/panel/page-header';
import { inclusionsToMap } from '@/domain/catalog/package-inclusions';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { redirect } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { requireUser } from '@/web/session';
import { panelMetadata } from '@/web/panel/page-metadata';

export const dynamic = 'force-dynamic';
export const generateMetadata = panelMetadata(['panel.crumbs.editPackage', 'panel.nav.menu']);

export default async function EditPackagePage({
  params,
}: {
  params: Promise<{ locale: Locale; id: string }>;
}) {
  const { locale, id } = await params;
  setRequestLocale(locale);
  const user = await requireUser(locale, `/ally/packages/${id}`, ['ally']);
  const { studio } = await getContainer();
  const view = await studio.getByUserId(user.id);
  if (!view || view.status === 'pending' || view.status === 'rejected' || view.status === 'removed')
    redirect({ href: '/ally/apply', locale });

  const pkg = view.packages.find((p) => p.id === id);
  if (!pkg) notFound();

  const initial: PackageEditorInitial = {
    name: { ...pkg.name },
    description: { ...pkg.description },
    pairing: { ...pkg.pairing },
    includedEquipment: { ...pkg.includedEquipment },
    durationMinutes: pkg.durationMinutes,
    minGuests: pkg.minGuests,
    maxGuests: pkg.maxGuests,
    courses: pkg.courses.map((c) => ({
      name: { ...c.name },
      mode: c.mode,
      chooseCount: c.chooseCount,
      dishIds: [...c.dishIds],
    })),
    tiers: pkg.tiers.map((t) => ({
      minGuests: t.minGuests,
      maxGuests: t.maxGuests,
      pricePesos: t.priceCents / 100,
    })),
    inclusions: inclusionsToMap(pkg.inclusions),
    inclusionsNote: { ...pkg.inclusionsNote },
  };

  const t = await getTranslations('studio.packages');
  return (
    <>
      <PageHeader
        title={`${t('edit')}: ${pickLocalized(pkg.name, locale)}`}
        description={t('intro')}
      >
        <AllyTabs section="menu" />
      </PageHeader>
      <PackageEditor
        packageId={pkg.id}
        initial={initial}
        dishes={view.dishes.map((d) => ({
          id: d.id,
          name: pickLocalized(d.name, locale),
          category: d.category,
        }))}
        bookedNote={pkg.hasBookings}
        guideline={await guidelineHint(view.guidelines, locale)}
      />
    </>
  );
}
