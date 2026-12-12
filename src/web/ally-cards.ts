import type { AllyListItem, AllyProfileView } from '@/application/read-models/catalog';
import type { AllyCardData } from '@/components/site/ally-card';
import { allyTypeUrlSegment } from '@/domain/ally/ally-type';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { formatMoney } from './format';
import { mediaUrl } from './site';

/**
 * Convierte un aliado del catálogo en los datos planos de su tarjeta. Si se tiene el perfil completo (portada de la
 * home), la primera foto de la galería es la segunda imagen de la tarjeta. Si la búsqueda traía invitados, la tarjeta
 * muestra el total estimado para ellos (P-01) y el enlace lleva `?guests=N` para que el perfil calcule con ese número.
 */
export function toAllyCard(
  ally: AllyListItem | AllyProfileView,
  locale: Locale,
  altFor: (name: string) => string,
): AllyCardData {
  const estimate = ally.guestEstimate;
  const avatar = mediaUrl(ally.avatarPath);
  const gallery = 'galleryPaths' in ally ? ally.galleryPaths : [];
  const firstGallery = gallery[0] ? mediaUrl(gallery[0]) : null;
  return {
    id: ally.id,
    slug: ally.slug,
    type: ally.type,
    href: `/${allyTypeUrlSegment(ally.type, locale)}/${ally.slug}${estimate ? `?guests=${estimate.guests}` : ''}`,
    name: ally.displayName,
    headline: pickLocalized(ally.headline, locale),
    zones: ally.zones.map((zone) => zone.name),
    priceFrom: ally.priceRange ? formatMoney(ally.priceRange.from, locale) : null,
    estimate: estimate
      ? {
          guests: estimate.guests,
          total: formatMoney(estimate.from, locale),
          fromTotal: !estimate.from.equals(estimate.to),
        }
      : null,
    rating: ally.rating,
    image: avatar ? { src: avatar, alt: altFor(ally.displayName) } : null,
    secondaryImage:
      avatar && firstGallery ? { src: firstGallery, alt: altFor(ally.displayName) } : null,
  };
}
