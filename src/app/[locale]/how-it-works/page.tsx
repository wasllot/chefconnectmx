import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ViewTransition } from 'react';
import { Cards, Cta, EditorialHero, Faq, Steps } from '@/components/sections';
import { photo } from '@/components/site/photos';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { dinerFaq, ruleValues } from '@/web/faq';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { cmsMetadata, cmsOverride } from '@/web/cms/page';
import { openGraphFor, pageAlternates } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: Locale }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const cms = await cmsOverride(locale, '/how-it-works');
  if (cms) return cmsMetadata(cms);
  const t = await getTranslations({ locale, namespace: 'pages.howItWorks' });
  return {
    title: t('metaTitle'),
    description: t('metaDescription'),
    alternates: pageAlternates(locale, () => '/how-it-works'),
    openGraph: openGraphFor(locale, { title: t('metaTitle'), description: t('metaDescription') }),
  };
}

/**
 * Cómo funciona (para comensales): cinco pasos con imagen pegajosa, lo que conviene saber antes de reservar y preguntas
 * frecuentes. Todas las cifras (plazos, anticipación) salen de las reglas del contenedor.
 */
export default async function HowItWorksPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  // Editable en el CMS: si hay una página publicada en esta ruta se pinta esa; esta versión en código es el respaldo.
  const cms = await cmsOverride(locale, '/how-it-works');
  if (cms) return <CmsPageView page={cms.page} preview={cms.preview} />;
  const t = await getTranslations('pages.howItWorks');
  const alt = await getTranslations('photos');
  const site = await getTranslations('site');
  const home = await getTranslations('home');
  const { rules } = await getContainer();
  const v = ruleValues(rules);
  const faq = await dinerFaq(locale, rules, [
    'payment',
    'lead',
    'cancel',
    'allyCancels',
    'contact',
  ]);

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <EditorialHero
          label={t('label')}
          title={t('title')}
          intro={t('intro')}
          image={photo('archSunset', alt('archSunset'))}
          primaryCta={{ label: home('ctaPrimary'), href: '/allies' }}
          secondaryCta={{ label: site('links.guarantee'), href: '/guarantee' }}
        />

        <Steps
          index="01"
          label={t('stepsLabel')}
          title={t('stepsTitle')}
          steps={[
            {
              title: t('steps.choose.title'),
              text: t('steps.choose.text'),
              image: photo('chefAndMixologist', alt('chefAndMixologist')),
            },
            {
              title: t('steps.request.title'),
              text: t('steps.request.text', {
                hours: v.responseHours,
                urgentHours: v.urgentHours,
                threshold: v.urgentThreshold,
              }),
              image: photo('handsPlating', alt('handsPlating')),
            },
            {
              title: t('steps.pay.title'),
              text: t('steps.pay.text'),
              image: photo('candlelitGlasses', alt('candlelitGlasses')),
            },
            {
              title: t('steps.coordinate.title'),
              text: t('steps.coordinate.text'),
              image: photo('herbsChopping', alt('herbsChopping')),
            },
            {
              title: t('steps.enjoy.title'),
              text: t('steps.enjoy.text'),
              image: photo('plating', alt('plating')),
            },
          ]}
          closing={t('closing')}
          cta={{ label: home('ctaPrimary'), href: '/allies' }}
        />

        <Cards
          index="02"
          label={t('before.label')}
          title={t('before.title')}
          items={[
            {
              icon: 'clock',
              title: t('before.lead.title', { hours: v.leadHours }),
              text: t('before.lead.text'),
            },
            {
              icon: 'map',
              title: t('before.zones.title'),
              text: t('before.zones.text'),
              link: { label: site('links.zones'), href: '/#zonas' },
            },
            { icon: 'price', title: t('before.price.title'), text: t('before.price.text') },
            { icon: 'shield', title: t('before.diet.title'), text: t('before.diet.text') },
          ]}
        />

        <Faq
          background="bone"
          index="03"
          label={site('links.faq')}
          title={home('faq.title')}
          items={faq}
          schema
          group="how-faq"
          cta={{ label: home('faq.cta'), href: '/faq' }}
        />

        <Cta
          title={t('ctaTitle')}
          primary={{ label: home('ctaPrimary'), href: '/allies' }}
          secondary={{ label: t('ctaSecondary'), href: '/guarantee' }}
          image={photo('homeDinnerTable', alt('homeDinnerTable'))}
        />
      </div>
    </ViewTransition>
  );
}
