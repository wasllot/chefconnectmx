import type { Metadata } from 'next';
import { getTranslations, setRequestLocale } from 'next-intl/server';
import { ViewTransition } from 'react';
import { z } from 'zod';
import { EditorialHero, Section } from '@/components/sections';
import { AllyCard, CheckIcon } from '@/components/site/ally-card';
import { Reveal } from '@/components/site/reveal';
import { ui } from '@/components/ui';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import { Money } from '@/domain/shared/money';
import type { Locale } from '@/domain/shared/types';
import { Link } from '@/i18n/navigation';
import { getContainer } from '@/infrastructure/container';
import { EntityJsonLd } from '@/components/seo/entity-json-ld';
import { toAllyCard } from '@/web/ally-cards';
import { listZones } from '@/web/catalog-data';
import { entitySeoMetadata } from '@/web/seo/entity-metadata';
import { openGraphFor, pageAlternates, profilePath } from '@/web/site';

export const dynamic = 'force-dynamic';

type Props = {
  params: Promise<{ locale: Locale }>;
  searchParams: Promise<Record<string, string | string[] | undefined>>;
};

/**
 * SEO del listado: el del panel SEO (plantilla + lo editado) vía la API o, sin ella, el escrito en código. El
 * canonical es siempre `/allies`, sin los filtros de la URL.
 */
export async function generateMetadata({ params }: Pick<Props, 'params'>): Promise<Metadata> {
  const { locale } = await params;
  const t = await getTranslations({ locale, namespace: 'meta' });
  return entitySeoMetadata(
    { entityType: 'listing', slug: 'allies', locale },
    {
      title: t('allies'),
      description: t('alliesDescription'),
      alternates: pageAlternates(locale, () => '/allies'),
      openGraph: openGraphFor(locale, { title: t('allies'), description: t('alliesDescription') }),
    },
  );
}

const first = (value: string | string[] | undefined) => (Array.isArray(value) ? value[0] : value);

/** Filtros de la URL; los valores inválidos simplemente se ignoran. */
const filtersSchema = z.object({
  type: z.enum(ALLY_TYPES).optional().catch(undefined),
  zone: z
    .string()
    .regex(/^[a-z0-9-]+$/)
    .optional()
    .catch(undefined),
  cuisine: z
    .string()
    .regex(/^[a-z0-9-]+$/)
    .optional()
    .catch(undefined),
  guests: z.coerce.number().int().min(1).max(200).optional().catch(undefined),
  date: z
    .string()
    .regex(/^\d{4}-\d{2}-\d{2}$/)
    .optional()
    .catch(undefined),
  maxPrice: z.coerce.number().int().min(1).max(1_000_000).optional().catch(undefined),
});
type Filters = z.infer<typeof filtersSchema>;

/** Consulta de la URL con un filtro cambiado (los demás se conservan). */
function queryWith(filters: Filters, change: Partial<Filters>): Record<string, string> {
  const merged = { ...filters, ...change };
  return Object.fromEntries(
    Object.entries(merged)
      .filter(([, value]) => value !== undefined && value !== '')
      .map(([key, value]) => [key, String(value)]),
  );
}

/**
 * Catálogo (RF-01): héroe editorial con chips de oficio y zona (enlaces, funcionan sin JS), panel de "más filtros"
 * (estilo, invitados, fecha, precio máximo) y cuadrícula de tarjetas 4:5.
 */
export default async function AlliesPage({ params, searchParams }: Props) {
  const { locale } = await params;
  setRequestLocale(locale);
  const t = await getTranslations('catalog');
  const meta = await getTranslations('meta');
  const types = await getTranslations('allyTypes');
  const alt = await getTranslations('photos');

  const raw = await searchParams;
  const filters = filtersSchema.parse({
    type: first(raw['type']),
    zone: first(raw['zone']),
    cuisine: first(raw['cuisine']),
    guests: first(raw['guests']),
    date: first(raw['date']),
    maxPrice: first(raw['maxPrice']),
  });

  const { catalog } = await getContainer();
  const [allies, zones, cuisines] = await Promise.all([
    catalog.search({
      ...(filters.type ? { type: filters.type } : {}),
      ...(filters.zone ? { zoneSlug: filters.zone } : {}),
      ...(filters.cuisine ? { cuisineSlug: filters.cuisine } : {}),
      ...(filters.guests ? { guests: filters.guests } : {}),
      ...(filters.date ? { date: filters.date } : {}),
      ...(filters.maxPrice ? { maxPricePerPerson: Money.pesos(filters.maxPrice) } : {}),
      limit: 48,
    }),
    listZones(),
    catalog.listCuisines(),
  ]);
  const cards = allies.map((ally) =>
    toAllyCard(ally, locale, (name) => alt('allyPortrait', { name })),
  );
  const advanced = [filters.cuisine, filters.guests, filters.date, filters.maxPrice].filter(
    (value) => value !== undefined,
  ).length;
  const chip = (active: boolean) => (active ? ui.chipActive : ui.chip);

  return (
    <ViewTransition enter="page" exit="page" default="none">
      <div>
        <EntityJsonLd
          query={{ entityType: 'listing', slug: 'allies', locale }}
          fallback={{
            title: meta('allies'),
            description: meta('alliesDescription'),
            path: '/allies',
            schemaType: 'CollectionPage',
          }}
          crumbs={[{ name: meta('allies'), path: '/allies' }]}
          items={allies.map((ally) => ({
            name: ally.displayName,
            path: profilePath(ally.type, ally.slug, locale),
          }))}
        />
        <EditorialHero
          label={t('label')}
          title={meta('allies')}
          intro={t('subtitle')}
          imageLayout="none"
        >
          <nav aria-label={t('filters.type')} className="flex flex-wrap gap-2">
            <Link
              href={{ pathname: '/allies', query: queryWith(filters, { type: undefined }) }}
              aria-current={!filters.type ? 'page' : undefined}
              className={chip(!filters.type)}
            >
              {t('filters.allTypes')}
            </Link>
            {ALLY_TYPES.map((type) => (
              <Link
                key={type}
                href={{ pathname: '/allies', query: queryWith(filters, { type }) }}
                aria-current={filters.type === type ? 'page' : undefined}
                className={chip(filters.type === type)}
              >
                {types(`${type}Plural`)}
              </Link>
            ))}
          </nav>
        </EditorialHero>

        <Section background="cream" spacing="none">
          <div className="border-b border-(--tone-line)">
            <div className="page-wrap flex flex-col gap-4 py-6 lg:flex-row lg:items-center lg:gap-8">
              <p className="label shrink-0 text-(--tone-accent)">{t('filters.zone')}</p>
              <nav
                aria-label={t('filters.zone')}
                className="no-scrollbar -mx-(--page-margin) flex gap-2 overflow-x-auto px-(--page-margin) lg:mx-0 lg:flex-wrap lg:px-0"
              >
                <Link
                  href={{ pathname: '/allies', query: queryWith(filters, { zone: undefined }) }}
                  aria-current={!filters.zone ? 'page' : undefined}
                  className={`${chip(!filters.zone)} shrink-0`}
                >
                  {t('filters.allZones')}
                </Link>
                {zones.map((zone) => (
                  <Link
                    key={zone.id}
                    href={{ pathname: '/allies', query: queryWith(filters, { zone: zone.slug }) }}
                    aria-current={filters.zone === zone.slug ? 'page' : undefined}
                    className={`${chip(filters.zone === zone.slug)} shrink-0`}
                  >
                    {zone.name}
                  </Link>
                ))}
              </nav>
            </div>
          </div>

          <details className="accordion group border-b border-(--tone-line)" open={advanced > 0}>
            <summary className="page-wrap flex min-h-14 items-center justify-between gap-4 py-3">
              <span className="flex items-center gap-3">
                <span className="text-sm font-semibold">{t('filters.more')}</span>
                {advanced > 0 && (
                  <span className="rounded-full bg-ink px-2.5 py-0.5 text-xs font-semibold text-cream">
                    {t('filters.active', { count: advanced })}
                  </span>
                )}
              </span>
              <span
                aria-hidden="true"
                className="accordion-icon relative inline-flex h-6 w-6 items-center justify-center rounded-full border border-(--tone-line-strong)"
              >
                <span className="absolute h-px w-2.5 bg-current" />
                <span className="absolute h-2.5 w-px bg-current" />
              </span>
            </summary>
            <form
              method="get"
              action={`/${locale}/allies`}
              aria-label={t('filters.title')}
              className="accordion-body page-wrap grid gap-4 pb-6 sm:grid-cols-2 lg:grid-cols-[1.4fr_0.8fr_1fr_1fr_auto] lg:items-end"
            >
              {filters.type && <input type="hidden" name="type" value={filters.type} />}
              {filters.zone && <input type="hidden" name="zone" value={filters.zone} />}
              <div>
                <label htmlFor="cuisine" className={ui.label}>
                  {t('filters.cuisine')}
                </label>
                <select
                  id="cuisine"
                  name="cuisine"
                  defaultValue={filters.cuisine ?? ''}
                  className={ui.input}
                >
                  <option value="">{t('filters.allCuisines')}</option>
                  {cuisines.map((cuisine) => (
                    <option key={cuisine.id} value={cuisine.slug}>
                      {cuisine.name[locale]}
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label htmlFor="guests" className={ui.label}>
                  {t('filters.guests')}
                </label>
                <input
                  id="guests"
                  name="guests"
                  type="number"
                  min={1}
                  max={200}
                  inputMode="numeric"
                  defaultValue={filters.guests}
                  className={ui.input}
                />
              </div>
              <div>
                <label htmlFor="date" className={ui.label}>
                  {t('filters.date')}
                </label>
                <input
                  id="date"
                  name="date"
                  type="date"
                  defaultValue={filters.date}
                  className={ui.input}
                />
              </div>
              <div>
                <label htmlFor="maxPrice" className={ui.label}>
                  {t('filters.maxPrice')}
                </label>
                <input
                  id="maxPrice"
                  name="maxPrice"
                  type="number"
                  min={1}
                  step={50}
                  inputMode="numeric"
                  defaultValue={filters.maxPrice}
                  className={ui.input}
                />
              </div>
              <div className="flex items-center gap-5">
                <button type="submit" className={ui.buttonPrimary}>
                  {t('filters.apply')}
                </button>
                <Link href="/allies" className="link-draw min-h-11 content-center text-sm">
                  {t('filters.clear')}
                </Link>
              </div>
            </form>
          </details>

          <div className="page-wrap pt-8 pb-(--section-y)" aria-live="polite">
            <div className="mb-8 flex flex-wrap items-baseline justify-between gap-x-8 gap-y-2">
              <p className="numeral text-title">{t('count', { count: allies.length })}</p>
              <p className="flex items-center gap-2 text-sm text-(--tone-muted)">
                <CheckIcon />
                {t('verifiedNote')}{' '}
                <Link href="/verification" className="link-draw font-semibold text-(--tone-fg)">
                  {t('verifiedLink')}
                </Link>
              </p>
            </div>
            {cards.length === 0 ? (
              <Reveal variant="fade" className="border-t border-(--tone-line) pt-8">
                <p className="measure text-lead text-(--tone-muted)">{t('empty')}</p>
                <Link href="/allies" className={`${ui.pillOutline} mt-6`}>
                  {t('filters.clear')}
                </Link>
              </Reveal>
            ) : (
              <ul className="grid gap-x-(--grid-gap) gap-y-12 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                {cards.map((ally, index) => (
                  <li key={ally.id}>
                    <AllyCard ally={ally} index={index % 4} />
                  </li>
                ))}
              </ul>
            )}
          </div>
        </Section>
      </div>
    </ViewTransition>
  );
}
