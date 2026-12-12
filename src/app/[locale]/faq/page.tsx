import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ViewTransition } from 'react';
import { Cta, EditorialHero, Faq } from '@/components/sections';
import { photo } from '@/components/site/photos';
import { ui } from '@/components/ui';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { allyFaq, dinerFaq } from '@/web/faq';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { cmsMetadata, cmsOverride } from '@/web/cms/page';
import { jsonLd, openGraphFor, pageAlternates } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: Locale }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  const cms = await cmsOverride(locale, '/faq');
  if (cms) return cmsMetadata(cms);
  const t = await getTranslations({ locale, namespace: 'pages.faq' });
  return {
    title: t('metaTitle'),
    description: t('metaDescription'),
    alternates: pageAlternates(locale, () => '/faq'),
    openGraph: openGraphFor(locale, { title: t('metaTitle'), description: t('metaDescription') }),
  };
}

/**
 * Preguntas frecuentes (P-04) en dos grupos: comensales y aliados. Un solo bloque `FAQPage` de datos estructurados con
 * todas las preguntas (sin prometer resultado enriquecido). Cifras desde `rules`.
 */
export default async function FaqPage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  // Editable en el CMS: si hay una página publicada en esta ruta se pinta esa; esta versión en código es el respaldo.
  const cms = await cmsOverride(locale, '/faq');
  if (cms) return <CmsPageView page={cms.page} preview={cms.preview} />;
  const t = await getTranslations('pages.faq');
  const legal = await getTranslations('legal');
  const site = await getTranslations('site');
  const alt = await getTranslations('photos');
  const { rules, config } = await getContainer();
  const [diner, ally] = await Promise.all([dinerFaq(locale, rules), allyFaq(locale, rules)]);
  const email = config.env.SUPPORT_EMAIL;

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{
            __html: jsonLd({
              '@context': 'https://schema.org',
              '@type': 'FAQPage',
              mainEntity: [...diner, ...ally].map((item) => ({
                '@type': 'Question',
                name: item.question,
                acceptedAnswer: { '@type': 'Answer', text: item.answer },
              })),
            }),
          }}
        />
        <EditorialHero label={t('label')} title={t('title')} intro={t('intro')} imageLayout="none">
          <nav aria-label={t('jump')} className="flex flex-wrap gap-2">
            <a href="#comensales" className={ui.chip}>
              {t('diner')}
            </a>
            <a href="#aliados" className={ui.chip}>
              {t('ally')}
            </a>
          </nav>
          <p className="mt-6 text-xs text-(--tone-muted)">{legal('reviewNote')}</p>
        </EditorialHero>

        <Faq
          id="comensales"
          index="01"
          label={t('dinerLabel')}
          title={t('diner')}
          items={diner}
          group="faq-diner"
        />
        <Faq
          id="aliados"
          background="bone"
          index="02"
          label={t('allyLabel')}
          title={t('ally')}
          items={ally}
          group="faq-ally"
          cta={{ label: site('links.becomeAlly'), href: '/become-an-ally' }}
        />

        <Cta
          title={t('contactTitle')}
          text={t('contactText', { email })}
          primary={{ label: t('contactCta'), href: `mailto:${email}` }}
          secondary={{ label: site('links.allAllies'), href: '/allies' }}
          image={photo('cocktailSpotlight', alt('cocktailSpotlight'))}
        />
      </div>
    </ViewTransition>
  );
}
