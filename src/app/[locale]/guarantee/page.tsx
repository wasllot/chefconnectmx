import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ViewTransition } from 'react';
import {
  Cards,
  Cta,
  EditorialHero,
  Faq,
  Section,
  SectionHeading,
  Trust,
} from '@/components/sections';
import { photo } from '@/components/site/photos';
import { Reveal } from '@/components/site/reveal';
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
  const cms = await cmsOverride(locale, '/guarantee');
  if (cms) return cmsMetadata(cms);
  const t = await getTranslations({ locale, namespace: 'pages.guarantee' });
  return {
    title: t('metaTitle'),
    description: t('metaDescription'),
    alternates: pageAlternates(locale, () => '/guarantee'),
    openGraph: openGraphFor(locale, { title: t('metaTitle'), description: t('metaDescription') }),
  };
}

/**
 * Garantía ChefConnect (P-03): sin cargo hasta que el aliado acepta, plazos de aceptación y pago, pago retenido hasta
 * después del servicio, reembolso o sustituto si el aliado cancela, tramos de cancelación, plazo real de un reembolso de
 * Mercado Pago, fuerza mayor y ventanas de reclamación. Todo sale de `rules` (las mismas reglas que aplica la reserva); el
 * texto está en revisión legal.
 */
export default async function GuaranteePage({ params }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  // Editable en el CMS: si hay una página publicada en esta ruta se pinta esa; esta versión en código es el respaldo.
  const cms = await cmsOverride(locale, '/guarantee');
  if (cms) return <CmsPageView page={cms.page} preview={cms.preview} />;
  const t = await getTranslations('pages.guarantee');
  const legal = await getTranslations('legal');
  const home = await getTranslations('home');
  const alt = await getTranslations('photos');
  const { rules } = await getContainer();
  const v = ruleValues(rules);
  const faq = await dinerFaq(locale, rules, ['cancel', 'allyCancels', 'problem', 'payment']);

  const tiers = [
    {
      when: t('cancellation.full.when', { days: v.fullRefundDays }),
      what: t('cancellation.full.what'),
    },
    {
      when: t('cancellation.partial.when', { from: v.partialRefundDays, to: v.fullRefundDays }),
      what: t('cancellation.partial.what', { percent: v.partialRefundPercent }),
    },
    {
      when: t('cancellation.none.when', { days: v.partialRefundDays }),
      what: t('cancellation.none.what'),
    },
  ];

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <EditorialHero
          label={t('label')}
          title={t('title')}
          intro={t('intro')}
          image={photo('setTable', alt('setTable'))}
          primaryCta={{ label: home('ctaPrimary'), href: '/allies' }}
        />

        <Trust
          background="cream"
          index="01"
          label={t('pillarsLabel')}
          title={t('pillarsTitle')}
          note={legal('reviewNote')}
          items={[
            {
              icon: 'shield',
              title: t('pillars.noCharge.title'),
              text: t('pillars.noCharge.text'),
            },
            {
              icon: 'clock',
              title: t('pillars.deadlines.title'),
              text: t('pillars.deadlines.text', {
                hours: v.responseHours,
                threshold: v.urgentThreshold,
                urgentHours: v.urgentHours,
              }),
            },
            {
              icon: 'coins',
              title: t('pillars.held.title'),
              text: t('pillars.held.text', { payoutHours: v.payoutHours }),
            },
            {
              icon: 'refresh',
              title: t('pillars.replacement.title'),
              text: t('pillars.replacement.text'),
            },
          ]}
        />

        <Section background="night" grain id="cancelacion" labelledBy="cancel-title">
          <div className="page-grid gap-y-10">
            <SectionHeading
              id="cancel-title"
              index="02"
              label={t('cancellation.label')}
              title={t('cancellation.title')}
              intro={t('cancellation.intro')}
            />
            <Reveal variant="slide" className="lg:col-span-7 lg:col-start-2">
              <table className="w-full border-collapse text-left">
                <caption className="sr-only">{t('cancellation.title')}</caption>
                <thead>
                  <tr className="border-b border-cream/20">
                    <th scope="col" className="label py-3 pr-6 font-semibold text-brand-400">
                      {t('cancellation.when')}
                    </th>
                    <th scope="col" className="label py-3 font-semibold text-brand-400">
                      {t('cancellation.refund')}
                    </th>
                  </tr>
                </thead>
                <tbody>
                  {tiers.map((tier) => (
                    <tr key={tier.when} className="border-b border-cream/12">
                      <th scope="row" className="py-5 pr-6 text-left font-normal text-cream/80">
                        {tier.when}
                      </th>
                      <td className="py-5 font-display text-title font-light text-cream">
                        {tier.what}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
              <p className="mt-6 text-sm text-cream/72">
                {t('cancellation.gatewayNote', { days: v.partialRefundDays })}
              </p>
              {/* Plazo real de un reembolso de Mercado Pago (P-03): regla configurable, no una promesa inventada. */}
              <p className="mt-3 text-sm text-cream/72">
                {t('cancellation.refundTiming', {
                  min: rules.refundProcessingBusinessDays.min,
                  max: rules.refundProcessingBusinessDays.max,
                })}
              </p>
            </Reveal>
            <Reveal
              variant="slide"
              index={1}
              className="border-t border-brand-500/60 pt-6 lg:col-span-3 lg:col-start-10"
            >
              <p className="label text-brand-400">{t('cancellation.forceMajeureTitle')}</p>
              <p className="mt-4 text-cream/80">
                {t('cancellation.forceMajeure', { months: v.rescheduleMonths })}
              </p>
            </Reveal>
          </div>
        </Section>

        <Cards
          background="bone"
          index="03"
          label={t('claims.label')}
          title={t('claims.title')}
          columns={3}
          items={[
            {
              icon: 'alert',
              title: t('claims.noncompliance.title'),
              text: t('claims.noncompliance.text', { hours: v.claimNoncomplianceHours }),
            },
            {
              icon: 'shield',
              title: t('claims.health.title'),
              text: t('claims.health.text', {
                health: v.claimHealthHours,
                damage: v.claimDamageHours,
              }),
            },
            { icon: 'coins', title: t('claims.paused.title'), text: t('claims.paused.text') },
          ]}
        />

        <Faq
          index="04"
          label={home('faq.label')}
          title={home('faq.title')}
          items={faq}
          schema
          group="guarantee-faq"
          cta={{ label: home('faq.cta'), href: '/faq' }}
        />

        <Cta
          title={t('ctaTitle')}
          primary={{ label: home('ctaPrimary'), href: '/allies' }}
          secondary={{ label: t('ctaSecondary'), href: '/faq' }}
          image={photo('handsPlating', alt('handsPlating'))}
        />
      </div>
    </ViewTransition>
  );
}
