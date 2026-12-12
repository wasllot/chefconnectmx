import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { notFound, permanentRedirect } from 'next/navigation';
import { cache, ViewTransition } from 'react';
import {
  Cta,
  EditorialHero,
  Gallery,
  Reviews,
  Section,
  SectionHeading,
} from '@/components/sections';
import { CheckIcon, allyPhotoTransitionName } from '@/components/site/ally-card';
import { BrandFrame, initialsOf } from '@/components/site/brand-frame';
import { LineIcon } from '@/components/site/icons';
import { PackageInclusions, toInclusionsData } from '@/components/site/package-inclusions';
import { Photo } from '@/components/site/photo';
import { PriceEstimator } from '@/components/site/price-estimator';
import { Reveal, RevealText } from '@/components/site/reveal';
import { Arrow } from '@/components/site/smart-link';
import { SpecList } from '@/components/site/spec-list';
import { StarRating } from '@/components/star-rating';
import { TrackEvent } from '@/components/track';
import { ui } from '@/components/ui';
import { allyTypeFromUrlSegment, allyTypeUrlSegment } from '@/domain/ally/ally-type';
import { OPERATING_TIME_ZONE } from '@/domain/shared/time';
import { isLocale, pickLocalized, type Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { formatMoney } from '@/web/format';
import { ruleValues } from '@/web/faq';
import { CmsPageView } from '@/components/cms/render/cms-page';
import { cmsMetadata, loadCmsPage, requireCmsPage } from '@/web/cms/page';
import { pathFromSegments } from '@/web/cms/paths';
import { entitySeoMetadata } from '@/web/seo/entity-metadata';
import { jsonLd, mediaUrl, openGraphFor, pageAlternates, profilePath, siteUrl } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = {
  params: Promise<{ locale: string; type: string; slug: string }>;
  searchParams: Promise<{ from?: string; guests?: string }>;
};

/** Una sola lectura por petición: la comparten los metadatos y la página. */
const loadProfile = cache(async (typeSegment: string, slug: string) => {
  const type = allyTypeFromUrlSegment(typeSegment);
  if (!type) return null;
  const { catalog, rules } = await getContainer();
  const profile = await catalog.getProfile(type, slug);
  return profile ? { type, profile, rules } : null;
});

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { locale, type: typeSegment, slug } = await params;
  if (!isLocale(locale)) return {};
  // Dos segmentos que no son un perfil (`/es/nosotros/equipo`): página del builder.
  if (!allyTypeFromUrlSegment(typeSegment)) {
    const loaded = await loadCmsPage(locale, pathFromSegments([typeSegment, slug]));
    return loaded.kind === 'page' ? cmsMetadata(loaded) : {};
  }
  const found = await loadProfile(typeSegment, slug);
  if (!found) return {};

  const types = await getTranslations({ locale, namespace: 'allyTypes' });
  const { profile, type } = found;
  const zones = profile.zones.map((z) => z.name).join(', ');
  const photo = mediaUrl(profile.avatarPath);
  // Metadatos actuales como respaldo; el módulo SEO los reemplaza con lo editado en su panel (plantillas y SEO propio).
  return entitySeoMetadata(
    { entityType: 'ally', slug, allyType: typeSegment, locale },
    {
      title: `${profile.displayName} · ${types(type)}`,
      description: `${pickLocalized(profile.headline, locale)} — ${zones}`,
      alternates: pageAlternates(locale, (l) => profilePath(type, slug, l)),
      openGraph: openGraphFor(locale, {
        title: profile.displayName,
        description: pickLocalized(profile.headline, locale),
        image: photo,
      }),
    },
  );
}

/** Fecha de revisión de la verificación (día, sin hora) en la zona horaria operativa. */
const reviewedOn = (date: Date, locale: Locale) =>
  new Intl.DateTimeFormat(locale === 'es' ? 'es-MX' : 'en-US', {
    dateStyle: 'long',
    timeZone: OPERATING_TIME_ZONE,
  }).format(date);

/** Invitados que trae la URL desde el catálogo (`?guests=6`); cualquier otra cosa se ignora. */
function guestsParam(value: string | undefined): number | undefined {
  const guests = Number(value);
  return Number.isInteger(guests) && guests >= 1 && guests <= 200 ? guests : undefined;
}

/**
 * Perfil público del aliado (RF-03): héroe con el retrato en arco (morfismo desde la tarjeta), ficha `dl` con qué se
 * verificó y cuándo (P-02), historia, galería, paquetes con su foto, tiempos (con foto de los platillos que la tienen),
 * escalones, "qué incluye / qué no" y total estimado para N invitados (P-01), reglas de la reserva con cifras de `rules`,
 * reseñas reales (o garantías si aún no hay) y llamado a reservar.
 */
export default async function ProfilePage({ params, searchParams }: Props) {
  const { from, guests: rawGuests } = await searchParams;
  const initialGuests = guestsParam(rawGuests);
  const { locale: rawLocale, type: typeSegment, slug } = await params;
  if (!isLocale(rawLocale)) notFound();
  const locale: Locale = rawLocale;
  setRequestLocale(locale);

  if (!allyTypeFromUrlSegment(typeSegment)) {
    const { page, preview } = await requireCmsPage(locale, pathFromSegments([typeSegment, slug]));
    return <CmsPageView page={page} preview={preview} />;
  }

  const found = await loadProfile(typeSegment, slug);
  if (!found) notFound();
  const { profile, type, rules } = found;

  // Una sola URL canónica por idioma: /es/mixologo/… y /en/mixologist/…
  if (typeSegment !== allyTypeUrlSegment(type, locale)) {
    permanentRedirect(`/${locale}${profilePath(type, slug, locale)}`);
  }

  const t = await getTranslations('profile');
  const catalogT = await getTranslations('catalog');
  const types = await getTranslations('allyTypes');
  const card = await getTranslations('sections.card');
  const guarantee = await getTranslations('pages.guarantee');
  const alt = await getTranslations('photos');
  const site = await getTranslations('site');
  const v = ruleValues(rules);

  const bookBase = profilePath(type, slug, locale);
  const avatarUrl = mediaUrl(profile.avatarPath);
  const galleryUrls = profile.galleryPaths.flatMap((path) => mediaUrl(path) ?? []);
  const zonesText = profile.zones.map((zone) => zone.name).join(' · ');
  const packages = profile.packages;
  const minGuests = packages.length ? Math.min(...packages.map((p) => p.minGuests)) : null;
  const maxGuests = packages.length ? Math.max(...packages.map((p) => p.maxGuests)) : null;
  const hours = packages.map((p) => p.durationMinutes / 60);
  const minHours = hours.length ? Math.min(...hours) : null;
  const maxHours = hours.length ? Math.max(...hours) : null;

  const structuredData = {
    '@context': 'https://schema.org',
    '@type': 'Service',
    name: `${profile.displayName} — ${types(type)}`,
    description: pickLocalized(profile.bio, locale),
    provider: { '@type': 'Person', name: profile.displayName },
    areaServed: profile.zones.map((zone) => ({ '@type': 'Place', name: zone.name })),
    url: `${siteUrl()}/${locale}${bookBase}`,
    ...(galleryUrls.length > 0 ? { image: galleryUrls } : {}),
    ...(profile.priceRange
      ? {
          offers: {
            '@type': 'AggregateOffer',
            priceCurrency: 'MXN',
            lowPrice: profile.priceRange.from.toPesos(),
            highPrice: profile.priceRange.to.toPesos(),
          },
        }
      : {}),
    ...(profile.rating
      ? {
          aggregateRating: {
            '@type': 'AggregateRating',
            ratingValue: profile.rating.average.toFixed(1),
            reviewCount: profile.rating.count,
          },
        }
      : {}),
  };

  const portrait = (
    <ViewTransition name={allyPhotoTransitionName(slug)} share="ally-photo" default="none">
      <div>
        {avatarUrl ? (
          <Photo
            image={{ src: avatarUrl, alt: alt('allyPortrait', { name: profile.displayName }) }}
            ratio="4/5"
            arch
            enter
            preload
            sizes="(min-width: 1024px) 32vw, 72vw"
          />
        ) : (
          <BrandFrame ratio="4/5" arch enter monogram={initialsOf(profile.displayName)} />
        )}
      </div>
    </ViewTransition>
  );

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <TrackEvent
          name="view_profile"
          params={{ item_name: profile.displayName, item_category: type }}
        />
        <script
          type="application/ld+json"
          dangerouslySetInnerHTML={{ __html: jsonLd(structuredData) }}
        />

        <EditorialHero
          back={{ label: t('back'), href: '/allies' }}
          label={`${types(type)} · ${zonesText}`}
          title={profile.displayName}
          intro={pickLocalized(profile.headline, locale)}
          media={portrait}
          primaryCta={{ label: t('cta.primary'), href: '#paquetes' }}
        >
          <div className="flex flex-wrap items-center gap-x-6 gap-y-3 text-sm">
            <Link
              href="/verification"
              className="inline-flex min-h-11 items-center gap-2 rounded-full border border-brand-500/60 px-4 font-semibold text-brand-300 transition-colors duration-300 hover:border-brand-400 hover:text-brand-200"
            >
              <CheckIcon className="h-4 w-4 text-brand-400" />
              {t('verified')}
            </Link>
            {profile.rating ? (
              <span className="inline-flex items-center gap-2 text-cream/80">
                <StarRating
                  value={profile.rating.average}
                  label={t('ratingValue', {
                    average: profile.rating.average.toFixed(1),
                    count: profile.rating.count,
                  })}
                />
                {profile.rating.average.toFixed(1)} ·{' '}
                {catalogT('reviews', { count: profile.rating.count })}
              </span>
            ) : (
              <span className="text-cream/70">{card('new')}</span>
            )}
            {profile.priceRange && (
              <span className="tabular text-cream/80">
                {card.rich('from', {
                  price: formatMoney(profile.priceRange.from, locale),
                  strong: (chunks) => (
                    <strong className="font-semibold text-cream">{chunks}</strong>
                  ),
                })}
              </span>
            )}
          </div>
        </EditorialHero>

        {/* Historia + ficha */}
        <Section background="cream" spacing="m">
          <div className="page-grid gap-y-12">
            <SectionHeading index="01" label={t('aboutLabel')} title={t('about')} size="m" />
            <Reveal variant="slide" className="lg:col-span-6 lg:col-start-2">
              <p className="measure text-lead whitespace-pre-line">
                {pickLocalized(profile.bio, locale)}
              </p>
              <p className="mt-6 text-sm text-(--tone-muted)">{t('outOfZone')}</p>
            </Reveal>
            <div className="lg:col-span-4 lg:col-start-9">
              <p className="label mb-4 text-(--tone-accent)">{t('factsLabel')}</p>
              <SpecList
                items={[
                  { label: t('craft'), value: types(type) },
                  { label: t('zones'), value: zonesText },
                  ...(profile.priceRange
                    ? [
                        {
                          label: t('priceLabel'),
                          value: (
                            <span className="tabular">
                              {t('priceValue', {
                                from: formatMoney(profile.priceRange.from, locale),
                                to: formatMoney(profile.priceRange.to, locale),
                              })}
                            </span>
                          ),
                        },
                      ]
                    : []),
                  ...(minGuests !== null && maxGuests !== null
                    ? [
                        {
                          label: t('guestsLabel'),
                          value: t('guestsValue', { min: minGuests, max: maxGuests }),
                        },
                      ]
                    : []),
                  ...(minHours !== null && maxHours !== null
                    ? [
                        {
                          label: t('durationLabel'),
                          value:
                            minHours === maxHours
                              ? t('duration', { hours: minHours })
                              : t('durationRange', { min: minHours, max: maxHours }),
                        },
                      ]
                    : []),
                  ...(profile.cuisines.length > 0
                    ? [
                        {
                          label: t('cuisines'),
                          value: profile.cuisines.map((c) => c.name[locale]).join(' · '),
                        },
                      ]
                    : []),
                  ...(profile.languages.length > 0
                    ? [{ label: t('languages'), value: profile.languages.join(' · ') }]
                    : []),
                  {
                    label: t('experienceLabel'),
                    value: t('yearsValue', { years: profile.experienceYears }),
                  },
                  {
                    label: t('ratingLabel'),
                    value: profile.rating
                      ? t('ratingValue', {
                          average: profile.rating.average.toFixed(1),
                          count: profile.rating.count,
                        })
                      : t('noReviews'),
                  },
                ]}
              />
              {profile.verification.checks.length > 0 && (
                <Reveal variant="slide" className="mt-10 border-t border-brand-500/70 pt-6">
                  <p className="label text-(--tone-accent)">{t('verification.label')}</p>
                  <h3
                    id="verification-title"
                    className="mt-3 flex items-center gap-2.5 font-display text-title font-light"
                  >
                    <CheckIcon className="h-5 w-5 shrink-0 text-(--tone-accent)" />
                    {t('verification.title')}
                  </h3>
                  <ul className="mt-4 space-y-2 text-[0.9375rem]">
                    {profile.verification.checks.map((check) => (
                      <li key={check} className="flex gap-2.5">
                        <span
                          aria-hidden="true"
                          className="mt-2.5 h-px w-3 shrink-0 bg-(--tone-accent)"
                        />
                        <span>
                          {check === 'experience'
                            ? t('verification.checks.experience', {
                                years: rules.ally.minExperienceYears,
                              })
                            : t(`verification.checks.${check}`)}
                        </span>
                      </li>
                    ))}
                  </ul>
                  {profile.verification.reviewedAt && (
                    <p className="mt-4 text-sm text-(--tone-muted)">
                      {t('verification.reviewed', {
                        date: reviewedOn(profile.verification.reviewedAt, locale),
                      })}
                    </p>
                  )}
                  <Link
                    href="/verification"
                    className={`${ui.linkDraw} mt-4 min-h-11 text-sm text-(--tone-fg)`}
                  >
                    {t('verification.more')}
                    <Arrow />
                  </Link>
                </Reveal>
              )}
            </div>
          </div>
        </Section>

        {galleryUrls.length > 0 && (
          <Gallery
            background="bone"
            index="02"
            label={t('galleryLabel')}
            title={t('galleryTitle')}
            railLabel={t('galleryRail', { name: profile.displayName })}
            images={galleryUrls.map((url, index) => ({
              src: url,
              alt: t('galleryAlt', { name: profile.displayName, n: index + 1 }),
            }))}
          />
        )}

        {/* Paquetes: tiempos, escalones, qué incluye / qué no y total estimado (P-01). */}
        <Section background="cream" spacing="m" id="paquetes" labelledBy="packages-title">
          <div className="page-grid">
            <SectionHeading
              id="packages-title"
              index={galleryUrls.length > 0 ? '03' : '02'}
              label={t('packagesLabel')}
              title={t('packagesTitle')}
              intro={t('packagesIntro')}
            />
          </div>
          <div className="page-grid mt-(--section-y-s) gap-y-(--section-y-s)">
            {packages.map((pkg, index) => {
              const name = pickLocalized(pkg.name, locale);
              const packagePhoto = mediaUrl(pkg.photoPath);
              const inclusions = toInclusionsData(
                pkg.inclusions,
                pkg.inclusionsNote ? pickLocalized(pkg.inclusionsNote, locale) : null,
              );
              return (
                <article
                  key={pkg.id}
                  aria-labelledby={`pkg-${pkg.id}`}
                  className="grid grid-cols-subgrid gap-y-8 border-t border-(--tone-line-strong) pt-8"
                >
                  <Reveal variant="slide" className="lg:col-span-4 lg:col-start-2">
                    <p className="numeral text-display-m text-(--tone-accent)">
                      {String(index + 1).padStart(2, '0')}
                    </p>
                    <h3
                      id={`pkg-${pkg.id}`}
                      className="mt-3 font-display text-display-m font-light"
                    >
                      {name}
                    </h3>
                    <p className="mt-4 text-(--tone-muted)">
                      {pickLocalized(pkg.description, locale)}
                    </p>
                    <p className="mt-5 flex flex-wrap gap-x-5 gap-y-1 text-sm">
                      <span className="inline-flex items-center gap-2">
                        <LineIcon name="clock" className="h-4 w-4 text-(--tone-accent)" />
                        {t('duration', { hours: pkg.durationMinutes / 60 })}
                      </span>
                      <span className="inline-flex items-center gap-2">
                        <LineIcon name="users" className="h-4 w-4 text-(--tone-accent)" />
                        {t('guestsRange', { min: pkg.minGuests, max: pkg.maxGuests })}
                      </span>
                    </p>
                    <div className="mt-6 border-t border-(--tone-line)">
                      <p className="label pt-4 text-(--tone-accent)">{t('priceTiers')}</p>
                      <ul className="mt-2">
                        {pkg.tiers.map((tier) => (
                          <li
                            key={tier.minGuests}
                            className="flex justify-between gap-4 border-b border-(--tone-line) py-2.5 text-sm"
                          >
                            <span>
                              {tier.minGuests === tier.maxGuests
                                ? t('tierSingle', { min: tier.minGuests })
                                : t('tierRow', { min: tier.minGuests, max: tier.maxGuests })}
                            </span>
                            <span className="tabular font-semibold">
                              {formatMoney(tier.pricePerPerson, locale)}{' '}
                              <span className="font-normal text-(--tone-muted)">
                                {t('perPerson')}
                              </span>
                            </span>
                          </li>
                        ))}
                      </ul>
                    </div>
                    <Link
                      href={{
                        pathname: `${bookBase}/book`,
                        query: { package: pkg.id, ...(from ? { from } : {}) },
                      }}
                      className={`${ui.pillGold} mt-8`}
                    >
                      {t('reserve')}
                      <Arrow />
                    </Link>
                  </Reveal>

                  <div className="space-y-8 lg:col-span-6 lg:col-start-7">
                    {packagePhoto && (
                      <Photo
                        image={{ src: packagePhoto, alt: t('packagePhoto', { name }) }}
                        ratio="3/2"
                        reveal
                        sizes="(min-width: 1024px) 45vw, 90vw"
                      />
                    )}
                    <Reveal variant="slide" index={1}>
                      <ul className="border-t border-(--tone-line)">
                        {pkg.courses.map((course) => (
                          <li key={course.id} className="border-b border-(--tone-line) py-4">
                            <p className="flex flex-wrap items-baseline justify-between gap-2">
                              <span className="font-semibold">
                                {pickLocalized(course.name, locale)}
                              </span>
                              <span className="label text-(--tone-accent)">
                                {course.mode === 'choose_n'
                                  ? t('chooseN', {
                                      count: course.chooseCount ?? 1,
                                      total: course.dishes.length,
                                    })
                                  : t('allIncluded')}
                              </span>
                            </p>
                            <ul className="mt-2 flex flex-wrap items-center gap-x-5 gap-y-2.5 text-sm text-(--tone-muted)">
                              {course.dishes.map((dish) => {
                                const dishName = pickLocalized(dish.name, locale);
                                const dishPhoto = mediaUrl(dish.photoPath);
                                return (
                                  <li key={dish.id} className="inline-flex items-center gap-2.5">
                                    {dishPhoto && (
                                      <Photo
                                        image={{ src: dishPhoto, alt: dishName }}
                                        ratio="1/1"
                                        sizes="48px"
                                        className="w-12 shrink-0 overflow-hidden rounded-full"
                                      />
                                    )}
                                    {dishName}
                                  </li>
                                );
                              })}
                            </ul>
                          </li>
                        ))}
                      </ul>
                      {pkg.pairing && (
                        <p className="mt-4 text-sm">
                          <span className="font-semibold">{t('pairing')}:</span>{' '}
                          {pickLocalized(pkg.pairing, locale)}
                        </p>
                      )}
                    </Reveal>

                    <Reveal variant="slide" index={2}>
                      <PackageInclusions
                        data={inclusions}
                        equipment={
                          pkg.includedEquipment
                            ? pickLocalized(pkg.includedEquipment, locale)
                            : null
                        }
                      />
                    </Reveal>

                    <Reveal variant="slide" index={3}>
                      <PriceEstimator
                        tiers={pkg.tiers.map((tier) => ({
                          min: tier.minGuests,
                          max: tier.maxGuests,
                          cents: tier.pricePerPerson.cents,
                        }))}
                        minGuests={pkg.minGuests}
                        maxGuests={pkg.maxGuests}
                        initialGuests={initialGuests}
                      />
                    </Reveal>
                  </div>
                </article>
              );
            })}
          </div>
        </Section>

        {/* Reglas de la reserva: todas las cifras salen de `rules`. */}
        <Section background="night" spacing="m" grain>
          <div className="page-grid gap-y-10">
            <div className="lg:col-span-4 lg:col-start-2">
              <p className="label text-brand-400">{t('policy.label')}</p>
              <RevealText
                text={t('policy.title')}
                className="mt-5 font-display text-display-m font-light"
              />
              <Link href="/guarantee" className={`${ui.linkDraw} mt-8 min-h-11 text-brand-300`}>
                {t('policy.more')}
                <Arrow />
              </Link>
            </div>
            <ul className="grid gap-px bg-cream/12 sm:grid-cols-3 lg:col-span-6 lg:col-start-7">
              {[
                {
                  title: t('policy.payment.title'),
                  text: t('policy.payment.text', { hours: v.responseHours }),
                },
                {
                  title: t('policy.lead.title', { hours: v.leadHours }),
                  text: t('policy.lead.text'),
                },
                {
                  title: t('policy.cancel.title'),
                  text: t('policy.cancel.text', {
                    full: v.fullRefundDays,
                    partial: v.partialRefundDays,
                    percent: v.partialRefundPercent,
                  }),
                },
              ].map((item, index) => (
                <Reveal
                  as="li"
                  key={item.title}
                  variant="slide"
                  index={index}
                  className="bg-night py-6 sm:px-5"
                >
                  <p className="numeral text-lg text-brand-400">
                    {String(index + 1).padStart(2, '0')}
                  </p>
                  <p className="mt-4 font-semibold">{item.title}</p>
                  <p className="mt-2 text-sm text-cream/72">{item.text}</p>
                </Reveal>
              ))}
            </ul>
          </div>
        </Section>

        <Reviews
          background="bone"
          label={t('reviewsLabel')}
          title={t('reviewsTitle')}
          reviews={profile.reviews
            .filter((review) => review.comment)
            .map((review) => ({
              author: review.reviewerName,
              rating: review.rating,
              text: review.comment ?? '',
            }))}
          empty={{
            title: t('reviewsEmptyTitle'),
            intro: t('noReviews'),
            items: [
              {
                icon: 'shield',
                title: guarantee('pillars.noCharge.title'),
                text: guarantee('pillars.noCharge.text'),
              },
              {
                icon: 'coins',
                title: guarantee('pillars.held.title'),
                text: guarantee('pillars.held.text', { payoutHours: v.payoutHours }),
              },
              {
                icon: 'refresh',
                title: guarantee('pillars.replacement.title'),
                text: guarantee('pillars.replacement.text'),
              },
            ],
            cta: { label: t('policy.more'), href: '/guarantee' },
          }}
        />

        <Cta
          background="charcoal"
          label={types(type)}
          title={t('cta.title')}
          text={t('cta.text', { name: profile.displayName })}
          primary={{ label: t('cta.primary'), href: '#paquetes' }}
          secondary={{ label: site('links.allAllies'), href: '/allies' }}
        />
      </div>
    </ViewTransition>
  );
}
