import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { headers } from 'next/headers';
import { notFound } from 'next/navigation';
import { ViewTransition } from 'react';
import { Cta, EditorialHero, Faq, FeaturedAllies, Steps, Zones } from '@/components/sections';
import { EntityJsonLd } from '@/components/seo/entity-json-ld';
import { photo, zonePhotoKey } from '@/components/site/photos';
import { isLocale, type Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { toAllyCard } from '@/web/ally-cards';
import { listZones } from '@/web/catalog-data';
import { dinerFaq } from '@/web/faq';
import { entitySeoMetadata } from '@/web/seo/entity-metadata';
import { reportNotFound } from '@/web/seo/not-found';
import { openGraphFor, pageAlternates, profilePath } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = { params: Promise<{ locale: string; zone: string }> };

async function loadZone(slug: string) {
  const { catalog, rules } = await getContainer();
  const zones = await listZones();
  const index = zones.findIndex((z) => z.slug === slug);
  return index >= 0 ? { zone: zones[index]!, index, zones, catalog, rules } : null;
}

/** Metadatos en código (respaldo si la API no responde) y base del JSON-LD. */
async function zoneCopy(locale: Locale, name: string) {
  const t = await getTranslations({ locale, namespace: 'landing' });
  return { title: t('zoneTitle', { zone: name }), description: t('zoneIntro', { zone: name }) };
}

/** SEO de la zona: el del panel SEO (plantilla + lo editado) vía la API o, sin ella, el escrito en código. */
export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale, zone: slug } = await params;
  if (!isLocale(locale)) return {};
  const found = await loadZone(slug);
  if (!found) {
    // Zona inexistente: queda en el monitor de 404 del panel SEO (de mejor esfuerzo, sin retrasar la respuesta).
    await reportNotFound({
      path: `/${locale}/zones/${slug}`,
      locale,
      referrer: (await headers()).get('referer'),
    });
    return {};
  }
  const { title, description } = await zoneCopy(locale, found.zone.name);
  return entitySeoMetadata(
    { entityType: 'zone', slug, locale },
    {
      title,
      description,
      alternates: pageAlternates(locale, () => `/zones/${slug}`),
      openGraph: openGraphFor(locale, { title, description }),
    },
  );
}

/**
 * Landing por zona ("chef privado en Sayulita", "private chef Punta de Mita"…): una página por zona e idioma, pensada
 * para posicionar en Google y para campañas pagadas. Lista a los aliados que atienden la zona, cómo funciona, preguntas
 * frecuentes con datos estructurados y las demás zonas.
 */
export default async function ZoneLandingPage({ params }: Props) {
  const { locale, zone: slug } = await params;
  if (!isLocale(locale)) notFound();
  setRequestLocale(locale);

  const found = await loadZone(slug);
  if (!found) notFound();
  const { zone, zones, catalog, rules } = found;
  const t = await getTranslations('landing');
  const home = await getTranslations('home');
  const alt = await getTranslations('photos');
  const allies = await catalog.search({ zoneSlug: zone.slug, limit: 24 });
  const cards = allies.map((ally) =>
    toAllyCard(ally, locale, (name) => alt('allyPortrait', { name })),
  );
  const heroPhoto = zonePhotoKey(zone.slug);
  const faq = await dinerFaq(locale, rules, ['lead', 'outOfZone', 'included', 'payment']);

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <EntityJsonLd
          query={{ entityType: 'zone', slug, locale }}
          fallback={{
            ...(await zoneCopy(locale, zone.name)),
            path: `/zones/${zone.slug}`,
            schemaType: 'CollectionPage',
          }}
          crumbs={[{ name: zone.name, path: `/zones/${zone.slug}` }]}
          items={allies.map((ally) => ({
            name: ally.displayName,
            path: profilePath(ally.type, ally.slug, locale),
          }))}
        />
        <EditorialHero
          label={t('zoneLabel')}
          title={t('zoneTitle', { zone: zone.name })}
          intro={t('zoneIntro', { zone: zone.name })}
          image={photo(heroPhoto, alt(heroPhoto))}
          primaryCta={{ label: t('cta'), href: `/allies?zone=${zone.slug}` }}
        />

        <FeaturedAllies
          layout="grid"
          index="01"
          label={zone.name}
          title={t('zoneAllies', { zone: zone.name })}
          allies={cards}
          emptyText={t('zoneEmpty', { zone: zone.name })}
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

        <Faq index="03" title={t('faqTitle')} items={faq} schema group="zone-faq" />

        <Zones
          index="04"
          title={t('otherZones')}
          zones={zones.map((z) => ({ label: z.name, href: `/zones/${z.slug}` }))}
          currentHref={`/zones/${zone.slug}`}
        />

        <Cta
          title={t('ctaTitle')}
          text={t('ctaText')}
          primary={{ label: t('cta'), href: `/allies?zone=${zone.slug}` }}
          image={photo('terraceCandle', alt('terraceCandle'))}
        />
      </div>
    </ViewTransition>
  );
}
