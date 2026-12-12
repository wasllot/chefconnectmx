import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ViewTransition } from 'react';
import { Cards, Cta, EditorialHero, Faq, Steps, TextImage } from '@/components/sections';
import { photo } from '@/components/site/photos';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { allyFaq, ruleValues } from '@/web/faq';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { cmsMetadata, cmsOverride } from '@/web/cms/page';
import { openGraphFor, pageAlternates } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: Locale }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const cms = await cmsOverride(locale, '/become-an-ally');
  if (cms) return cmsMetadata(cms);
  const t = await getTranslations({ locale, namespace: 'pages.becomeAlly' });
  const { rules } = await getContainer();
  const description = t('metaDescription', { years: rules.ally.minExperienceYears });
  return {
    title: t('metaTitle'),
    description,
    alternates: pageAlternates(locale, () => '/become-an-ally'),
    openGraph: openGraphFor(locale, { title: t('metaTitle'), description }),
  };
}

/**
 * Página de venta para aliados: beneficios del sitio actual (gratis, tu estilo, tus precios, promoción, reseñas, fotos),
 * requisitos (los documentos que de verdad pide la solicitud), proceso hasta el primer cobro y preguntas de aliados.
 * Comisión, plazos y mínimos desde `rules`. Lleva al formulario de alta (`/ally/apply`).
 */
export default async function BecomeAllyPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  // Editable en el CMS: si hay una página publicada en esta ruta se pinta esa; esta versión en código es el respaldo.
  const cms = await cmsOverride(locale, '/become-an-ally');
  if (cms) return <CmsPageView page={cms.page} preview={cms.preview} />;
  const t = await getTranslations('pages.becomeAlly');
  const alt = await getTranslations('photos');
  const { rules } = await getContainer();
  const v = ruleValues(rules);
  const faq = await allyFaq(locale, rules);

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <EditorialHero
          label={t('label')}
          title={t('title')}
          intro={t('intro')}
          image={photo('kitchenFire', alt('kitchenFire'))}
          primaryCta={{ label: t('primary'), href: '/ally/apply' }}
          secondaryCta={{ label: t('secondary'), href: '#requisitos' }}
        />

        <Cards
          index="01"
          label={t('benefitsLabel')}
          title={t('benefitsTitle')}
          columns={3}
          items={[
            {
              icon: 'coins',
              title: t('benefits.free.title'),
              text: t('benefits.free.text', { percent: v.commissionPercent }),
            },
            { icon: 'sparkles', title: t('benefits.style.title'), text: t('benefits.style.text') },
            {
              icon: 'price',
              title: t('benefits.prices.title'),
              text: t('benefits.prices.text', { min: v.packagesMin, max: v.packagesMax }),
            },
            { icon: 'gift', title: t('benefits.promo.title'), text: t('benefits.promo.text') },
            { icon: 'star', title: t('benefits.reviews.title'), text: t('benefits.reviews.text') },
            { icon: 'camera', title: t('benefits.photos.title'), text: t('benefits.photos.text') },
          ]}
        />

        <TextImage
          id="requisitos"
          background="bone"
          label={t('requirementsLabel')}
          title={t('requirementsTitle')}
          paragraphs={[t('requirementsText')]}
          bullets={[
            t('requirements.experience', { years: v.minExperienceYears }),
            t('requirements.ine'),
            t('requirements.address'),
            t('requirements.ids'),
            t('requirements.photo'),
            t('requirements.clabe'),
          ]}
          primaryCta={{ label: t('primary'), href: '/ally/apply' }}
          image={photo('chefAndMixologist', alt('chefAndMixologist'))}
          ratio="5/4"
        />

        <Steps
          layout="columns"
          index="02"
          label={t('processLabel')}
          title={t('processTitle')}
          steps={[
            { title: t('process.apply.title'), text: t('process.apply.text') },
            { title: t('process.review.title'), text: t('process.review.text') },
            { title: t('process.profile.title'), text: t('process.profile.text') },
            {
              title: t('process.requests.title'),
              text: t('process.requests.text', { hours: v.responseHours }),
            },
            {
              title: t('process.payout.title'),
              text: t('process.payout.text', {
                percent: v.commissionPercent,
                payoutHours: v.payoutHours,
              }),
            },
          ]}
        />

        <Faq index="03" title={t('faqTitle')} items={faq} schema group="ally-faq" />

        <Cta
          background="night"
          title={t('ctaTitle')}
          primary={{ label: t('primary'), href: '/ally/apply' }}
          note={t('ctaNote')}
          image={photo('plating', alt('plating'))}
        />
      </div>
    </ViewTransition>
  );
}
