import type { Metadata } from 'next';
import { notFound } from 'next/navigation';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ViewTransition } from 'react';
import {
  Cards,
  Faq,
  FeaturedAllies,
  Hero,
  ImageBand,
  Occasions,
  Reviews,
  Statement,
  Steps,
  TextImage,
  Trust,
  Zones,
} from '@/components/sections';
import { ALLY_TYPE_PHOTOS, OCCASION_PHOTOS, photo } from '@/components/site/photos';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import { isLocale, type Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { OCCASIONS } from '@/lib/occasions';
import { toAllyCard } from '@/web/ally-cards';
import { listZones } from '@/web/catalog-data';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { cmsMetadata, cmsOverride } from '@/web/cms/page';
import { dinerFaq } from '@/web/faq';
import { pageAlternates } from '@/web/site';

// Lee la base de datos en cada visita (aliados destacados): no se prerenderiza en la compilación.
export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: Locale }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale } = await params;
  if (!isLocale(locale)) return {};
  const cms = await cmsOverride(locale, '/');
  if (cms) return cmsMetadata(cms);
  return { alternates: pageAlternates(locale, () => '') };
}

/**
 * Portada «la campana y la brasa» (02 §6.6): héroe con el arco, declaración con cifras reales, los tres oficios,
 * aliados destacados, cómo funciona, ocasiones, zonas, confianza, preguntas, reseñas reales e invitación a aliados.
 * Todas las cifras salen de las reglas de negocio del contenedor y del catálogo.
 */
export default async function HomePage({ params }: Props) {
  const { locale } = await params;
  // `/favicon.ico`, `/wp-login.php`…: cualquier ruta de un segmento llega aquí como «idioma». El diseño ya responde 404,
  // pero la página se pinta en paralelo y no debe consultar la API con un idioma inventado.
  if (!isLocale(locale)) notFound();
  setRequestLocale(locale);
  // Página de sistema del CMS (plantilla `home`): si hay una publicada se pinta esa; si no, esta portada en código.
  const cms = await cmsOverride(locale, '/');
  if (cms) return <CmsPageView page={cms.page} preview={cms.preview} />;

  const t = await getTranslations('home');
  const landing = await getTranslations('landing');
  const alt = await getTranslations('photos');
  const guarantee = await getTranslations('pages.guarantee');
  const { catalog, rules } = await getContainer();

  // Las zonas se comparten con el pie en la misma petición (`listZones` con `cache`).
  const [featured, zones] = await Promise.all([catalog.search({ limit: 3 }), listZones()]);
  // Perfiles completos de los destacados: segunda foto de la tarjeta y reseñas reales (nunca inventadas).
  const profiles = (
    await Promise.all(featured.map((ally) => catalog.getProfile(ally.type, ally.slug)))
  ).filter((profile) => profile !== null);
  const cards = featured.map((ally) =>
    toAllyCard(profiles.find((p) => p.id === ally.id) ?? ally, locale, (name) =>
      alt('allyPortrait', { name }),
    ),
  );
  const reviews = profiles
    .flatMap((profile) =>
      profile.reviews
        .filter((review) => review.comment)
        .map((review) => ({ review, ally: profile.displayName })),
    )
    .sort((a, b) => b.review.createdAt.getTime() - a.review.createdAt.getTime())
    .slice(0, 3)
    .map(({ review, ally }) => ({
      author: review.reviewerName,
      rating: review.rating,
      text: review.comment ?? '',
      context: t('reviews.context', { ally }),
    }));

  const faqItems = await dinerFaq(locale, rules, [
    'payment',
    'included',
    'cancel',
    'allyCancels',
    'allergies',
  ]);
  const zoneLinks = zones.map((zone) => ({ label: zone.name, href: `/zones/${zone.slug}` }));

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <Hero
          eyebrow={t('eyebrow')}
          title={t('title')}
          subtitle={t('subtitle')}
          primaryCta={{ label: t('ctaPrimary'), href: '/allies' }}
          secondaryCta={{ label: t('ctaSecondary'), href: '/how-it-works' }}
          image={photo('handsPlating', alt('handsPlating'))}
          facts={[t('facts.verified'), t('facts.price'), t('facts.secure')]}
          zones={zoneLinks}
          zonesLabel={t('zonesLabel')}
        />

        <Statement
          index="01"
          label={t('statement.label')}
          text={t('statement.text')}
          figures={[
            {
              value: String(zones.length),
              label: t('statement.zones', { count: zones.length }),
            },
            { value: String(ALLY_TYPES.length), label: t('statement.crafts') },
            { value: `${rules.ally.minExperienceYears}+`, label: t('statement.experience') },
            { value: `${rules.minLeadTimeHours} h`, label: t('statement.lead') },
          ]}
        />

        <Cards
          background="night"
          spacing="m"
          layout="panels"
          index="02"
          label={t('types.label')}
          title={t('types.title')}
          items={[
            {
              title: t('types.chef.title'),
              text: t('types.chef.text'),
              image: photo(ALLY_TYPE_PHOTOS.chef, ''),
              link: { label: t('types.chef.cta'), href: '/allies?type=chef' },
            },
            {
              title: t('types.mixologist.title'),
              text: t('types.mixologist.text'),
              image: photo(ALLY_TYPE_PHOTOS.mixologist, ''),
              link: { label: t('types.mixologist.cta'), href: '/allies?type=mixologist' },
            },
            {
              title: t('types.sommelier.title'),
              text: t('types.sommelier.text'),
              image: photo(ALLY_TYPE_PHOTOS.sommelier, ''),
              link: { label: t('types.sommelier.cta'), href: '/allies?type=sommelier' },
            },
          ]}
        />

        <FeaturedAllies
          index="03"
          label={t('featuredLabel')}
          title={t('featuredTitle')}
          intro={t('featuredIntro')}
          allies={cards}
          cta={{ label: t('viewAll'), href: '/allies' }}
        />

        <Steps
          index="04"
          label={t('how.label')}
          title={t('howTitle')}
          steps={[
            {
              title: t('steps.one.title'),
              text: t('steps.one.text'),
              image: photo('chefAndMixologist', alt('chefAndMixologist')),
            },
            {
              title: t('steps.two.title'),
              text: t('steps.two.text', { hours: rules.responseWindowHours }),
              image: photo('seafoodPlating', alt('seafoodPlating')),
            },
            {
              title: t('steps.three.title'),
              text: t('steps.three.text'),
              image: photo('plating', alt('plating')),
            },
          ]}
          closing={t('how.closing')}
          cta={{ label: t('how.cta'), href: '/how-it-works' }}
        />

        <Occasions
          id="ocasiones"
          index="05"
          label={t('occasions.label')}
          title={t('occasions.title')}
          intro={t('occasions.intro')}
          items={OCCASIONS.map((occasion) => ({
            label: landing(`occasions.${occasion}.title`),
            text: landing(`occasions.${occasion}.intro`),
            href: `/occasions/${occasion}`,
            image: photo(OCCASION_PHOTOS[occasion], ''),
          }))}
        />

        <Zones
          id="zonas"
          index="06"
          label={t('zones.label')}
          title={t('zonesTitle')}
          intro={t('zones.intro')}
          zones={zoneLinks}
        />

        <Trust
          background="cream"
          index="07"
          label={t('pillars.label')}
          title={t('trustTitle')}
          items={[
            {
              icon: 'verified',
              title: t('pillars.verified.title'),
              text: t('pillars.verified.text'),
              link: { label: t('pillars.verified.link'), href: '/verification' },
            },
            { icon: 'price', title: t('pillars.price.title'), text: t('pillars.price.text') },
            {
              icon: 'shield',
              title: t('pillars.secure.title'),
              text: t('pillars.secure.text'),
              link: { label: t('pillars.secure.link'), href: '/guarantee' },
            },
            {
              icon: 'calendar',
              title: t('pillars.cancel.title'),
              text: t('pillars.cancel.text', {
                days: rules.cancellation.fullRefundMoreThanDays,
              }),
              link: { label: t('pillars.cancel.link'), href: '/guarantee#cancelacion' },
            },
          ]}
        />

        <Faq
          background="cream"
          ruleTop
          index="08"
          label={t('faq.label')}
          title={t('faq.title')}
          group="home-faq"
          items={faqItems}
          cta={{ label: t('faq.cta'), href: '/faq' }}
        />

        <Reviews
          background="bone"
          index="09"
          label={t('reviews.label')}
          title={t('reviews.title')}
          reviews={reviews}
          empty={{
            title: t('reviews.emptyTitle'),
            intro: t('reviews.emptyIntro'),
            items: [
              {
                icon: 'shield',
                title: guarantee('pillars.noCharge.title'),
                text: guarantee('pillars.noCharge.text'),
              },
              {
                icon: 'coins',
                title: guarantee('pillars.held.title'),
                text: guarantee('pillars.held.text', { payoutHours: rules.payoutDelayHours }),
              },
              {
                icon: 'refresh',
                title: guarantee('pillars.replacement.title'),
                text: guarantee('pillars.replacement.text'),
              },
            ],
            cta: { label: t('pillars.secure.link'), href: '/guarantee' },
          }}
        />

        <ImageBand
          image={photo('longTable', alt('longTable'))}
          text={t('network')}
          caption="ChefConnectMX"
        />

        <TextImage
          background="charcoal"
          label={t('ally.label')}
          title={t('ally.title')}
          paragraphs={[t('ally.text'), t('ally.text2')]}
          primaryCta={{ label: t('ally.cta'), href: '/become-an-ally' }}
          secondaryCta={{ label: t('ally.secondary'), href: '/verification' }}
          image={photo('pastry', alt('pastry'))}
          ratio="4/5"
          arch
        />
      </div>
    </ViewTransition>
  );
}
