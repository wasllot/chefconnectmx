import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { headers } from 'next/headers';
import { notFound } from 'next/navigation';
import { ViewTransition } from 'react';
import { Cta, EditorialHero, Faq, FeaturedAllies, Occasions, Steps } from '@/components/sections';
import { EntityJsonLd } from '@/components/seo/entity-json-ld';
import { OCCASION_PHOTOS, photo } from '@/components/site/photos';
import { isLocale, type Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { OCCASIONS, isOccasion, type Occasion } from '@/lib/occasions';
import { toAllyCard } from '@/web/ally-cards';
import { dinerFaq } from '@/web/faq';
import { entitySeoMetadata } from '@/web/seo/entity-metadata';
import { reportNotFound } from '@/web/seo/not-found';
import { openGraphFor, pageAlternates } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: string; occasion: string }> };

/** Metadatos en código (respaldo si la API no responde) y base del JSON-LD. */
async function occasionCopy(locale: Locale, occasion: Occasion) {
  const t = await getTranslations({ locale, namespace: 'landing' });
  return {
    title: t(`occasions.${occasion}.title`),
    description: t(`occasions.${occasion}.intro`),
  };
}

/** SEO de la ocasión: el del panel SEO (plantilla + lo editado) vía la API o, sin ella, el escrito en código. */
export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale, occasion } = await params;
  if (!isLocale(locale)) return {};
  if (!isOccasion(occasion)) {
    // Ocasión inexistente: queda en el monitor de 404 del panel SEO (de mejor esfuerzo, sin retrasar la respuesta).
    await reportNotFound({
      path: `/${locale}/occasions/${occasion}`,
      locale,
      referrer: (await headers()).get('referer'),
    });
    return {};
  }
  const { title, description } = await occasionCopy(locale, occasion);
  return entitySeoMetadata(
    { entityType: 'occasion', slug: occasion, locale },
    {
      title,
      description,
      alternates: pageAlternates(locale, () => `/occasions/${occasion}`),
      openGraph: openGraphFor(locale, { title, description }),
    },
  );
}

/** Landing por ocasión (Navidad, Año Nuevo, cumpleaños, cena romántica, despedida, bodas pequeñas). */
export default async function OccasionLandingPage({ params }: Props) {
  const { locale, occasion } = await params;
  if (!isLocale(locale) || !isOccasion(occasion)) notFound();
  setRequestLocale(locale);

  const t = await getTranslations('landing');
  const home = await getTranslations('home');
  const alt = await getTranslations('photos');
  const { catalog, rules } = await getContainer();
  const allies = await catalog.search({ limit: 6 });
  const cards = allies.map((ally) =>
    toAllyCard(ally, locale, (name) => alt('allyPortrait', { name })),
  );
  const heroPhoto = OCCASION_PHOTOS[occasion];
  const faq = await dinerFaq(locale, rules, ['lead', 'included', 'allergies', 'cancel']);

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <EntityJsonLd
          query={{ entityType: 'occasion', slug: occasion, locale }}
          fallback={{
            ...(await occasionCopy(locale, occasion)),
            path: `/occasions/${occasion}`,
            schemaType: 'CollectionPage',
          }}
          crumbs={[{ name: t(`occasions.${occasion}.title`), path: `/occasions/${occasion}` }]}
        />
        <EditorialHero
          label={t('occasionLabel')}
          title={t(`occasions.${occasion}.title`)}
          intro={t(`occasions.${occasion}.intro`)}
          image={photo(heroPhoto, alt(heroPhoto))}
          primaryCta={{ label: t('cta'), href: '/allies' }}
        />

        <FeaturedAllies
          layout="grid"
          index="01"
          label={t('occasionLabel')}
          title={t('occasionAllies')}
          allies={cards}
          cta={{ label: t('cta'), href: '/allies' }}
        />

        <Steps
          background="bone"
          layout="columns"
          index="02"
          label={home('how.label')}
          title={home('howTitle')}
          steps={[
            { title: home('steps.one.title'), text: home('steps.one.text') },
            {
              title: home('steps.two.title'),
              text: home('steps.two.text', { hours: rules.responseWindowHours }),
            },
            { title: home('steps.three.title'), text: home('steps.three.text') },
          ]}
          cta={{ label: home('how.cta'), href: '/how-it-works' }}
        />

        <Faq index="03" title={t('faqTitle')} items={faq} schema group="occasion-faq" />

        <Occasions
          index="04"
          title={t('otherOccasions')}
          items={OCCASIONS.filter((o) => o !== occasion).map((o) => ({
            label: t(`occasions.${o}.title`),
            text: t(`occasions.${o}.intro`),
            href: `/occasions/${o}`,
            image: photo(OCCASION_PHOTOS[o], ''),
          }))}
        />

        <Cta
          title={t('ctaTitle')}
          text={t('ctaText')}
          primary={{ label: t('cta'), href: '/allies' }}
          image={photo('chefAndMixologist', alt('chefAndMixologist'))}
        />
      </div>
    </ViewTransition>
  );
}
