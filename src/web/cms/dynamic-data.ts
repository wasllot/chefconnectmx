import 'server-only';
import { getTranslations } from 'next-intl/server';
import {
  DEFAULT_ALLY_LIMIT,
  EMPTY_DYNAMIC_DATA,
  allyQueryKey,
  type CmsDynamicData,
} from '@/components/cms/blocks/context';
import type { AllyCardData, ReviewItem } from '@/components/sections';
import { OCCASION_PHOTOS, photo } from '@/components/site/photos';
import type { Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { OCCASIONS } from '@/lib/occasions';
import { toAllyCard } from '@/web/ally-cards';
import { listZones } from '@/web/catalog-data';
import type { DynamicNeeds } from './dynamic-needs';

export { dynamicNeeds, type DynamicNeeds } from './dynamic-needs';

/**
 * Resuelve en el servidor los datos de los bloques dinámicos (aliados del catálogo, zonas, ocasiones y reseñas reales),
 * igual que la portada en código. Es de mejor esfuerzo: si el catálogo falla, el bloque se pinta vacío (o con su estado
 * vacío) y la página no se cae.
 */
export async function loadDynamicData(
  needs: DynamicNeeds,
  locale: Locale,
): Promise<CmsDynamicData> {
  const wantsAny = needs.zones || needs.occasions || needs.reviews > 0 || needs.allies.length > 0;
  if (!wantsAny) return EMPTY_DYNAMIC_DATA;

  try {
    const { catalog, rules } = await getContainer();
    const alt = await getTranslations({ locale, namespace: 'photos' });
    const altFor = (name: string) => alt('allyPortrait', { name });

    const zonesPromise = needs.zones ? listZones() : Promise.resolve([]);
    const alliesPromise = Promise.all(
      needs.allies.map(async (query) => {
        const list = await catalog.search({
          ...(query.allyType && query.allyType !== 'any' ? { type: query.allyType } : {}),
          ...(query.zone ? { zoneSlug: query.zone } : {}),
          limit: query.limit ?? DEFAULT_ALLY_LIMIT,
        });
        return [allyQueryKey(query), list] as const;
      }),
    );
    const [zones, allyLists] = await Promise.all([zonesPromise, alliesPromise]);

    // Perfiles completos (segunda foto de la tarjeta y reseñas reales), una sola vez por aliado.
    const listed = allyLists.flatMap(([, list]) => list);
    const reviewSource =
      needs.reviews > 0 && listed.length === 0 ? await catalog.search({ limit: 3 }) : [];
    const unique = new Map([...listed, ...reviewSource].map((ally) => [ally.id, ally]));
    const profiles = (
      await Promise.all(
        [...unique.values()].map((ally) => catalog.getProfile(ally.type, ally.slug)),
      )
    ).filter((profile) => profile !== null);
    const profileOf = (id: string) => profiles.find((profile) => profile.id === id);

    const allies: Record<string, readonly AllyCardData[]> = {};
    for (const [key, list] of allyLists) {
      allies[key] = list.map((ally) => toAllyCard(profileOf(ally.id) ?? ally, locale, altFor));
    }

    let reviews: readonly ReviewItem[] = [];
    let reviewFallback: CmsDynamicData['reviewFallback'] = [];
    if (needs.reviews > 0) {
      const home = await getTranslations({ locale, namespace: 'home' });
      reviews = profiles
        .flatMap((profile) =>
          profile.reviews
            .filter((review) => review.comment)
            .map((review) => ({ review, ally: profile.displayName })),
        )
        .sort((a, b) => b.review.createdAt.getTime() - a.review.createdAt.getTime())
        .slice(0, needs.reviews)
        .map(({ review, ally }) => ({
          author: review.reviewerName,
          rating: review.rating,
          text: review.comment ?? '',
          context: home('reviews.context', { ally }),
        }));
      const guarantee = await getTranslations({ locale, namespace: 'pages.guarantee' });
      reviewFallback = [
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
      ];
    }

    let occasions: CmsDynamicData['occasions'] = [];
    if (needs.occasions) {
      const landing = await getTranslations({ locale, namespace: 'landing' });
      occasions = OCCASIONS.map((occasion) => ({
        label: landing(`occasions.${occasion}.title`),
        text: landing(`occasions.${occasion}.intro`),
        href: `/occasions/${occasion}`,
        image: photo(OCCASION_PHOTOS[occasion], ''),
      }));
    }

    return {
      zones: zones.map((zone) => ({ label: zone.name, href: `/zones/${zone.slug}` })),
      allies,
      reviews,
      occasions,
      reviewFallback,
    };
  } catch (error) {
    console.error('[cms] no se pudieron leer los datos dinámicos', error);
    return EMPTY_DYNAMIC_DATA;
  }
}
