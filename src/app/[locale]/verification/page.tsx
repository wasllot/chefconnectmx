import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ViewTransition } from 'react';
import { Cards, Cta, EditorialHero, Trust } from '@/components/sections';
import { photo } from '@/components/site/photos';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { ruleValues } from '@/web/faq';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { cmsMetadata, cmsOverride } from '@/web/cms/page';
import { openGraphFor, pageAlternates } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: Locale }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const cms = await cmsOverride(locale, '/verification');
  if (cms) return cmsMetadata(cms);
  const t = await getTranslations({ locale, namespace: 'pages.verification' });
  const { rules } = await getContainer();
  const description = t('metaDescription', { years: rules.ally.minExperienceYears });
  return {
    title: t('metaTitle'),
    description,
    alternates: pageAlternates(locale, () => '/verification'),
    openGraph: openGraphFor(locale, { title: t('metaTitle'), description }),
  };
}

/**
 * Qué verificamos (P-02): SOLO lo que la aplicación de verdad revisa o valida — documentos de la solicitud de alta
 * (INE, comprobante de domicilio, CV, foto profesional, constancia fiscal), formato de CURP y RFC, experiencia mínima,
 * CLABE con dígito verificador y la lista de publicación del perfil —, la regla contra la contratación externa y lo que
 * la verificación NO es (no es un seguro). Cifras desde `rules`; texto en revisión legal.
 */
export default async function VerificationPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  // Editable en el CMS: si hay una página publicada en esta ruta se pinta esa; esta versión en código es el respaldo.
  const cms = await cmsOverride(locale, '/verification');
  if (cms) return <CmsPageView page={cms.page} preview={cms.preview} />;
  const t = await getTranslations('pages.verification');
  const legal = await getTranslations('legal');
  const home = await getTranslations('home');
  const alt = await getTranslations('photos');
  const { rules } = await getContainer();
  const v = ruleValues(rules);

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <EditorialHero
          label={t('label')}
          title={t('title')}
          intro={t('intro')}
          image={photo('knifeHerbs', alt('knifeHerbs'))}
          primaryCta={{ label: home('ctaPrimary'), href: '/allies' }}
        />

        <Cards
          index="01"
          label={t('checksLabel')}
          title={t('checksTitle')}
          intro={t('checksIntro')}
          columns={3}
          items={[
            { icon: 'id', title: t('checks.identity.title'), text: t('checks.identity.text') },
            { icon: 'home', title: t('checks.address.title'), text: t('checks.address.text') },
            { icon: 'file', title: t('checks.tax.title'), text: t('checks.tax.text') },
            {
              icon: 'chef',
              title: t('checks.experience.title'),
              text: t('checks.experience.text', { years: v.minExperienceYears }),
            },
            { icon: 'bank', title: t('checks.payout.title'), text: t('checks.payout.text') },
            {
              icon: 'verified',
              title: t('checks.profile.title'),
              text: t('checks.profile.text', {
                min: v.bioMin,
                max: v.bioMax,
                photos: v.minPhotos,
                pmin: v.packagesMin,
                pmax: v.packagesMax,
              }),
            },
          ]}
        />

        <Trust
          background="night"
          index="02"
          label={t('rulesLabel')}
          title={t('rulesTitle')}
          note={legal('reviewNote')}
          items={[
            {
              icon: 'scale',
              title: t('conductTitle'),
              text: t('conduct', { count: v.warningsBeforeRemoval }),
            },
            { icon: 'alert', title: t('notCoveredTitle'), text: t('notCovered') },
          ]}
        />

        <Cta
          title={t('ctaTitle')}
          primary={{ label: home('ctaPrimary'), href: '/allies' }}
          secondary={{ label: t('ctaSecondary'), href: '/become-an-ally' }}
          image={photo('chefAndMixologist', alt('chefAndMixologist'))}
        />
      </div>
    </ViewTransition>
  );
}
