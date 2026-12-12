import 'server-only';
import { getTranslations } from 'next-intl/server';
import type { CmsBlockData, CmsPuckData, CmsTemplate } from '@/application/read-models/cms';
import type { BusinessRules } from '@/domain/rules/business-rules';
import type { Locale } from '@/domain/shared/types';
import { ALLY_TYPE_PHOTOS } from '@/components/site/photos';
import { allyFaq, dinerFaq, ruleValues } from '@/web/faq';
import type { StarterKey } from './keys';
import {
  block,
  brandImage,
  faqItems,
  headingHtml,
  link,
  pairsHtml,
  paragraphsHtml,
} from './helpers';

/**
 * «Crear desde el diseño actual»: el `Data` de Puck equivalente a la portada y a las páginas de confianza en código, a
 * partir de los **mismos mensajes** (`messages/*.json`), las cifras de las reglas de negocio y las fotos del registro de la
 * marca. Se crea como borrador: el editor parte del contenido real y la página pública no cambia hasta que se publique.
 *
 * Las piezas que no son bloques del catálogo (la tabla de cancelación de la garantía, los atajos del FAQ) pasan a texto
 * enriquecido con el mismo contenido.
 */
export { STARTER_KEYS, STARTER_PATHS, isStarterKey, type StarterKey } from './keys';

export interface StarterPage {
  readonly path: string;
  readonly title: string;
  readonly template: CmsTemplate;
  readonly puck: CmsPuckData;
}

interface StarterContext {
  readonly locale: Locale;
  readonly rules: BusinessRules;
  readonly supportEmail: string;
}

const data = (title: string, content: CmsBlockData[]): CmsPuckData => ({
  root: { props: { title } },
  content,
  zones: {},
});

export async function buildStarter(key: StarterKey, context: StarterContext): Promise<StarterPage> {
  switch (key) {
    case 'home':
      return home(context);
    case 'how-it-works':
      return howItWorks(context);
    case 'guarantee':
      return guarantee(context);
    case 'verification':
      return verification(context);
    case 'become-an-ally':
      return becomeAlly(context);
    case 'faq':
      return faq(context);
  }
}

async function home({ locale, rules }: StarterContext): Promise<StarterPage> {
  const t = await getTranslations({ locale, namespace: 'home' });
  const alt = await getTranslations({ locale, namespace: 'photos' });
  const meta = await getTranslations({ locale, namespace: 'meta' });
  const faq = await dinerFaq(locale, rules, [
    'payment',
    'included',
    'cancel',
    'allyCancels',
    'allergies',
  ]);
  // Título de la portada = el título del sitio por omisión (la plantilla SEO agrega el nombre del sitio).
  const title = meta('defaultTitle');
  return {
    path: '/',
    title,
    template: 'home',
    puck: data(title, [
      block('Hero', {
        eyebrow: t('eyebrow'),
        title: t('title'),
        subtitle: t('subtitle'),
        primaryCta: link(t('ctaPrimary'), '/allies'),
        secondaryCta: link(t('ctaSecondary'), '/how-it-works'),
        image: brandImage('handsPlating', alt('handsPlating')),
        facts: [t('facts.verified'), t('facts.price'), t('facts.secure')].map((text) => ({ text })),
        showZones: true,
        zonesLabel: t('zonesLabel'),
        scrub: true,
      }),
      // Las cifras de la portada en código salen de las reglas y del catálogo; aquí quedan como texto editable.
      block('Statement', {
        index: '01',
        label: t('statement.label'),
        text: t('statement.text'),
        figures: [
          { value: '3', label: t('statement.crafts') },
          { value: `${rules.ally.minExperienceYears}+`, label: t('statement.experience') },
          { value: `${rules.minLeadTimeHours} h`, label: t('statement.lead') },
        ],
      }),
      block('Cards', {
        background: 'night',
        spacing: 'm',
        layout: 'panels',
        index: '02',
        label: t('types.label'),
        title: t('types.title'),
        items: [
          {
            title: t('types.chef.title'),
            text: t('types.chef.text'),
            image: brandImage(ALLY_TYPE_PHOTOS.chef, ''),
            link: link(t('types.chef.cta'), '/allies?type=chef'),
          },
          {
            title: t('types.mixologist.title'),
            text: t('types.mixologist.text'),
            image: brandImage(ALLY_TYPE_PHOTOS.mixologist, ''),
            link: link(t('types.mixologist.cta'), '/allies?type=mixologist'),
          },
          {
            title: t('types.sommelier.title'),
            text: t('types.sommelier.text'),
            image: brandImage(ALLY_TYPE_PHOTOS.sommelier, ''),
            link: link(t('types.sommelier.cta'), '/allies?type=sommelier'),
          },
        ],
      }),
      block('FeaturedAllies', {
        index: '03',
        label: t('featuredLabel'),
        title: t('featuredTitle'),
        intro: t('featuredIntro'),
        allyType: 'any',
        zone: '',
        limit: 3,
        layout: 'editorial',
        cta: link(t('viewAll'), '/allies'),
      }),
      block('Steps', {
        index: '04',
        label: t('how.label'),
        title: t('howTitle'),
        layout: 'sticky',
        steps: [
          {
            title: t('steps.one.title'),
            text: t('steps.one.text'),
            image: brandImage('chefAndMixologist', alt('chefAndMixologist')),
          },
          {
            title: t('steps.two.title'),
            text: t('steps.two.text', { hours: rules.responseWindowHours }),
            image: brandImage('seafoodPlating', alt('seafoodPlating')),
          },
          {
            title: t('steps.three.title'),
            text: t('steps.three.text'),
            image: brandImage('plating', alt('plating')),
          },
        ],
        closing: t('how.closing'),
        cta: link(t('how.cta'), '/how-it-works'),
      }),
      block('Occasions', {
        anchor: 'ocasiones',
        index: '05',
        label: t('occasions.label'),
        title: t('occasions.title'),
        intro: t('occasions.intro'),
      }),
      block('Zones', {
        anchor: 'zonas',
        index: '06',
        label: t('zones.label'),
        title: t('zonesTitle'),
        intro: t('zones.intro'),
      }),
      block('Trust', {
        background: 'cream',
        index: '07',
        label: t('pillars.label'),
        title: t('trustTitle'),
        items: [
          {
            icon: 'verified',
            title: t('pillars.verified.title'),
            text: t('pillars.verified.text'),
            link: link(t('pillars.verified.link'), '/verification'),
          },
          { icon: 'price', title: t('pillars.price.title'), text: t('pillars.price.text') },
          {
            icon: 'shield',
            title: t('pillars.secure.title'),
            text: t('pillars.secure.text'),
            link: link(t('pillars.secure.link'), '/guarantee'),
          },
          {
            icon: 'calendar',
            title: t('pillars.cancel.title'),
            text: t('pillars.cancel.text', { days: rules.cancellation.fullRefundMoreThanDays }),
            link: link(t('pillars.cancel.link'), '/guarantee#cancelacion'),
          },
        ],
      }),
      block('Faq', {
        background: 'cream',
        ruleTop: true,
        index: '08',
        label: t('faq.label'),
        title: t('faq.title'),
        layout: 'split',
        schema: true,
        items: faqItems(faq),
        cta: link(t('faq.cta'), '/faq'),
      }),
      block('Reviews', {
        background: 'bone',
        index: '09',
        label: t('reviews.label'),
        title: t('reviews.title'),
        limit: 3,
        emptyTitle: t('reviews.emptyTitle'),
        emptyIntro: t('reviews.emptyIntro'),
      }),
      block('ImageBand', {
        image: brandImage('longTable', alt('longTable')),
        text: t('network'),
        caption: 'ChefConnectMX',
        ratio: '21/9',
      }),
      block('TextImage', {
        background: 'charcoal',
        label: t('ally.label'),
        title: t('ally.title'),
        body: paragraphsHtml(`${t('ally.text')}\n\n${t('ally.text2')}`),
        primaryCta: link(t('ally.cta'), '/become-an-ally'),
        secondaryCta: link(t('ally.secondary'), '/verification'),
        image: brandImage('pastry', alt('pastry')),
        ratio: '4/5',
        arch: true,
      }),
    ]),
  };
}

async function howItWorks({ locale, rules }: StarterContext): Promise<StarterPage> {
  const t = await getTranslations({ locale, namespace: 'pages.howItWorks' });
  const alt = await getTranslations({ locale, namespace: 'photos' });
  const site = await getTranslations({ locale, namespace: 'site' });
  const home = await getTranslations({ locale, namespace: 'home' });
  const v = ruleValues(rules);
  const faq = await dinerFaq(locale, rules, [
    'payment',
    'lead',
    'cancel',
    'allyCancels',
    'contact',
  ]);
  const title = t('title');
  return {
    path: '/how-it-works',
    title: t('label'),
    template: 'default',
    puck: data(title, [
      block('EditorialHero', {
        label: t('label'),
        title,
        intro: t('intro'),
        image: brandImage('archSunset', alt('archSunset')),
        primaryCta: link(home('ctaPrimary'), '/allies'),
        secondaryCta: link(site('links.guarantee'), '/guarantee'),
      }),
      block('Steps', {
        index: '01',
        label: t('stepsLabel'),
        title: t('stepsTitle'),
        layout: 'sticky',
        steps: [
          {
            title: t('steps.choose.title'),
            text: t('steps.choose.text'),
            image: brandImage('chefAndMixologist', alt('chefAndMixologist')),
          },
          {
            title: t('steps.request.title'),
            text: t('steps.request.text', {
              hours: v.responseHours,
              urgentHours: v.urgentHours,
              threshold: v.urgentThreshold,
            }),
            image: brandImage('handsPlating', alt('handsPlating')),
          },
          {
            title: t('steps.pay.title'),
            text: t('steps.pay.text'),
            image: brandImage('candlelitGlasses', alt('candlelitGlasses')),
          },
          {
            title: t('steps.coordinate.title'),
            text: t('steps.coordinate.text'),
            image: brandImage('herbsChopping', alt('herbsChopping')),
          },
          {
            title: t('steps.enjoy.title'),
            text: t('steps.enjoy.text'),
            image: brandImage('plating', alt('plating')),
          },
        ],
        closing: t('closing'),
        cta: link(home('ctaPrimary'), '/allies'),
      }),
      block('Cards', {
        index: '02',
        label: t('before.label'),
        title: t('before.title'),
        items: [
          {
            icon: 'clock',
            title: t('before.lead.title', { hours: v.leadHours }),
            text: t('before.lead.text'),
          },
          {
            icon: 'map',
            title: t('before.zones.title'),
            text: t('before.zones.text'),
            link: link(site('links.zones'), '/#zonas'),
          },
          { icon: 'price', title: t('before.price.title'), text: t('before.price.text') },
          { icon: 'shield', title: t('before.diet.title'), text: t('before.diet.text') },
        ],
      }),
      block('Faq', {
        background: 'bone',
        index: '03',
        label: site('links.faq'),
        title: home('faq.title'),
        items: faqItems(faq),
        schema: true,
        cta: link(home('faq.cta'), '/faq'),
      }),
      block('Cta', {
        title: t('ctaTitle'),
        primary: link(home('ctaPrimary'), '/allies'),
        secondary: link(t('ctaSecondary'), '/guarantee'),
        imageMode: 'photo',
        image: brandImage('homeDinnerTable', alt('homeDinnerTable')),
      }),
    ]),
  };
}

async function guarantee({ locale, rules }: StarterContext): Promise<StarterPage> {
  const t = await getTranslations({ locale, namespace: 'pages.guarantee' });
  const legal = await getTranslations({ locale, namespace: 'legal' });
  const home = await getTranslations({ locale, namespace: 'home' });
  const alt = await getTranslations({ locale, namespace: 'photos' });
  const v = ruleValues(rules);
  const faq = await dinerFaq(locale, rules, ['cancel', 'allyCancels', 'problem', 'payment']);
  const title = t('title');
  const tiers = [
    {
      term: t('cancellation.full.when', { days: v.fullRefundDays }),
      detail: t('cancellation.full.what'),
    },
    {
      term: t('cancellation.partial.when', { from: v.partialRefundDays, to: v.fullRefundDays }),
      detail: t('cancellation.partial.what', { percent: v.partialRefundPercent }),
    },
    {
      term: t('cancellation.none.when', { days: v.partialRefundDays }),
      detail: t('cancellation.none.what'),
    },
  ];
  return {
    path: '/guarantee',
    title: t('label'),
    template: 'default',
    puck: data(title, [
      block('EditorialHero', {
        label: t('label'),
        title,
        intro: t('intro'),
        image: brandImage('setTable', alt('setTable')),
        primaryCta: link(home('ctaPrimary'), '/allies'),
      }),
      block('Trust', {
        background: 'cream',
        index: '01',
        label: t('pillarsLabel'),
        title: t('pillarsTitle'),
        note: legal('reviewNote'),
        items: [
          { icon: 'shield', title: t('pillars.noCharge.title'), text: t('pillars.noCharge.text') },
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
        ],
      }),
      // La tabla de cancelación del código pasa a texto enriquecido (mismas filas y notas).
      block('RichText', {
        background: 'night',
        anchor: 'cancelacion',
        label: t('cancellation.label'),
        title: t('cancellation.title'),
        width: 'text',
        body: [
          paragraphsHtml(t('cancellation.intro')),
          pairsHtml(tiers),
          paragraphsHtml(t('cancellation.gatewayNote', { days: v.partialRefundDays })),
          headingHtml(t('cancellation.forceMajeureTitle')),
          paragraphsHtml(t('cancellation.forceMajeure', { months: v.rescheduleMonths })),
        ].join(''),
      }),
      block('Cards', {
        background: 'bone',
        index: '03',
        label: t('claims.label'),
        title: t('claims.title'),
        columns: '3',
        items: [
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
        ],
      }),
      block('Faq', {
        index: '04',
        label: home('faq.label'),
        title: home('faq.title'),
        items: faqItems(faq),
        schema: true,
        cta: link(home('faq.cta'), '/faq'),
      }),
      block('Cta', {
        title: t('ctaTitle'),
        primary: link(home('ctaPrimary'), '/allies'),
        secondary: link(t('ctaSecondary'), '/faq'),
        imageMode: 'photo',
        image: brandImage('handsPlating', alt('handsPlating')),
      }),
    ]),
  };
}

async function verification({ locale, rules }: StarterContext): Promise<StarterPage> {
  const t = await getTranslations({ locale, namespace: 'pages.verification' });
  const legal = await getTranslations({ locale, namespace: 'legal' });
  const home = await getTranslations({ locale, namespace: 'home' });
  const alt = await getTranslations({ locale, namespace: 'photos' });
  const v = ruleValues(rules);
  const title = t('title');
  return {
    path: '/verification',
    title: t('label'),
    template: 'default',
    puck: data(title, [
      block('EditorialHero', {
        label: t('label'),
        title,
        intro: t('intro'),
        image: brandImage('knifeHerbs', alt('knifeHerbs')),
        primaryCta: link(home('ctaPrimary'), '/allies'),
      }),
      block('Cards', {
        index: '01',
        label: t('checksLabel'),
        title: t('checksTitle'),
        columns: '3',
        items: [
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
        ],
      }),
      block('Trust', {
        background: 'night',
        index: '02',
        label: t('rulesLabel'),
        title: t('rulesTitle'),
        note: legal('reviewNote'),
        items: [
          {
            icon: 'scale',
            title: t('conductTitle'),
            text: t('conduct', { count: v.warningsBeforeRemoval }),
          },
          { icon: 'alert', title: t('notCoveredTitle'), text: t('notCovered') },
        ],
      }),
      block('Cta', {
        title: t('ctaTitle'),
        primary: link(home('ctaPrimary'), '/allies'),
        secondary: link(t('ctaSecondary'), '/become-an-ally'),
        imageMode: 'photo',
        image: brandImage('chefAndMixologist', alt('chefAndMixologist')),
      }),
    ]),
  };
}

async function becomeAlly({ locale, rules }: StarterContext): Promise<StarterPage> {
  const t = await getTranslations({ locale, namespace: 'pages.becomeAlly' });
  const alt = await getTranslations({ locale, namespace: 'photos' });
  const v = ruleValues(rules);
  const faq = await allyFaq(locale, rules);
  const title = t('title');
  return {
    path: '/become-an-ally',
    title: t('label'),
    template: 'landing',
    puck: data(title, [
      block('EditorialHero', {
        label: t('label'),
        title,
        intro: t('intro'),
        image: brandImage('kitchenFire', alt('kitchenFire')),
        primaryCta: link(t('primary'), '/ally/apply'),
        secondaryCta: link(t('secondary'), '#requisitos'),
      }),
      block('Cards', {
        index: '01',
        label: t('benefitsLabel'),
        title: t('benefitsTitle'),
        columns: '3',
        items: [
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
        ],
      }),
      block('TextImage', {
        anchor: 'requisitos',
        background: 'bone',
        label: t('requirementsLabel'),
        title: t('requirementsTitle'),
        body: paragraphsHtml(t('requirementsText')),
        bullets: [
          t('requirements.experience', { years: v.minExperienceYears }),
          t('requirements.ine'),
          t('requirements.address'),
          t('requirements.ids'),
          t('requirements.photo'),
          t('requirements.clabe'),
        ].map((text) => ({ text })),
        primaryCta: link(t('primary'), '/ally/apply'),
        image: brandImage('chefAndMixologist', alt('chefAndMixologist')),
        ratio: '5/4',
      }),
      block('Steps', {
        layout: 'columns',
        index: '02',
        label: t('processLabel'),
        title: t('processTitle'),
        steps: [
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
        ],
      }),
      block('Faq', { index: '03', title: t('faqTitle'), items: faqItems(faq), schema: true }),
      block('Cta', {
        background: 'night',
        title: t('ctaTitle'),
        primary: link(t('primary'), '/ally/apply'),
        note: t('ctaNote'),
        imageMode: 'photo',
        image: brandImage('plating', alt('plating')),
      }),
    ]),
  };
}

async function faq({ locale, rules, supportEmail }: StarterContext): Promise<StarterPage> {
  const t = await getTranslations({ locale, namespace: 'pages.faq' });
  const legal = await getTranslations({ locale, namespace: 'legal' });
  const site = await getTranslations({ locale, namespace: 'site' });
  const alt = await getTranslations({ locale, namespace: 'photos' });
  const [diner, ally] = await Promise.all([dinerFaq(locale, rules), allyFaq(locale, rules)]);
  const title = t('title');
  return {
    path: '/faq',
    title: t('label'),
    template: 'default',
    puck: data(title, [
      block('EditorialHero', {
        label: t('label'),
        title,
        intro: `${t('intro')} ${legal('reviewNote')}`,
        imageLayout: 'none',
        primaryCta: link(t('diner'), '#comensales'),
        secondaryCta: link(t('ally'), '#aliados'),
      }),
      // Un solo bloque con datos estructurados `FAQPage` por página.
      block('Faq', {
        anchor: 'comensales',
        index: '01',
        label: t('dinerLabel'),
        title: t('diner'),
        items: faqItems(diner),
        schema: true,
      }),
      block('Faq', {
        anchor: 'aliados',
        background: 'bone',
        index: '02',
        label: t('allyLabel'),
        title: t('ally'),
        items: faqItems(ally),
        cta: link(site('links.becomeAlly'), '/become-an-ally'),
      }),
      block('Cta', {
        title: t('contactTitle'),
        text: t('contactText', { email: supportEmail }),
        primary: link(t('contactCta'), `mailto:${supportEmail}`),
        secondary: link(site('links.allAllies'), '/allies'),
        imageMode: 'photo',
        image: brandImage('cocktailSpotlight', alt('cocktailSpotlight')),
      }),
    ]),
  };
}
