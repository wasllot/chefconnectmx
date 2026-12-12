import 'server-only';
import { getTranslations } from 'next-intl/server';
import type { ResolveEntityQuery } from '@/application/ports/seo';
import type { CatalogEntityType } from '@/application/read-models/seo-admin';
import type { TemplateVars } from '@/domain/seo/templates';
import { pickLocalized, type Locale } from '@/domain/shared/types';
import { getContainer } from '@/infrastructure/container';
import { OCCASIONS, isOccasion } from '@/lib/occasions';
import { formatMoney } from '../format';
import { profilePath } from '../site';

/** Entidad del catálogo vista desde el panel SEO. */
export interface CatalogEntity {
  readonly type: CatalogEntityType;
  /** Id de `seo_meta` (UUID del aliado o la zona, clave de la ocasión, `allies`). */
  readonly id: string;
  readonly slug: string;
  readonly label: string;
  /** Ruta pública sin idioma en cada idioma. */
  readonly pathFor: (locale: Locale) => string;
  /** Consulta de `GET /seo/resolve`. */
  readonly resolveQuery: (locale: Locale) => ResolveEntityQuery;
}

/** Página máxima del catálogo en la API. */
const CATALOG_PAGE = 100;

/** Aliados publicados del catálogo, en páginas de 100 (hasta 500: el mercado es regional). */
async function publishedAllies() {
  const { catalog } = await getContainer();
  const all: Awaited<ReturnType<typeof catalog.search>>[number][] = [];
  for (let offset = 0; offset < 500; offset += CATALOG_PAGE) {
    const page = await catalog.search({ limit: CATALOG_PAGE, offset });
    all.push(...page);
    if (page.length < CATALOG_PAGE) break;
  }
  return all;
}

/** Entidades de un tipo, para el listado del SEO de entidades. */
export async function listCatalogEntities(
  type: CatalogEntityType,
  locale: Locale,
): Promise<readonly CatalogEntity[]> {
  const { catalog } = await getContainer();
  if (type === 'zone') {
    return (await catalog.listZones()).map((zone) => ({
      type,
      id: zone.id,
      slug: zone.slug,
      label: zone.name,
      pathFor: () => `/zones/${zone.slug}`,
      resolveQuery: (l) => ({ entityType: 'zone', slug: zone.slug, locale: l, entityId: zone.id }),
    }));
  }
  if (type === 'occasion') {
    const t = await getTranslations({ locale, namespace: 'landing' });
    return OCCASIONS.map((occasion) => ({
      type,
      id: occasion,
      slug: occasion,
      label: t(`occasions.${occasion}.title`),
      pathFor: () => `/occasions/${occasion}`,
      resolveQuery: (l) => ({ entityType: 'occasion', slug: occasion, locale: l }),
    }));
  }
  if (type === 'listing') {
    const t = await getTranslations({ locale, namespace: 'meta' });
    return [
      {
        type,
        id: 'allies',
        slug: 'allies',
        label: t('allies'),
        pathFor: () => '/allies',
        resolveQuery: (l) => ({ entityType: 'listing', slug: 'allies', locale: l }),
      },
    ];
  }
  return (await publishedAllies()).map((ally) => ({
    type,
    id: ally.id,
    slug: ally.slug,
    label: ally.displayName,
    pathFor: (l) => profilePath(ally.type, ally.slug, l),
    resolveQuery: (l) => ({
      entityType: 'ally',
      slug: ally.slug,
      allyType: ally.type,
      locale: l,
      entityId: ally.id,
    }),
  }));
}

/**
 * Una entidad y las variables de su plantilla en el idioma dado (las mismas que arma la API: nombre, tipo, zona,
 * cocina, precio desde, extracto…), para la vista previa en vivo del editor. `null` si no existe o no está publicada.
 */
export async function findCatalogEntity(
  type: CatalogEntityType,
  id: string,
  locale: Locale,
): Promise<{ readonly entity: CatalogEntity; readonly vars: TemplateVars } | null> {
  if (type === 'occasion' && !isOccasion(id)) return null;
  const entity = (await listCatalogEntities(type, locale)).find((candidate) => candidate.id === id);
  if (!entity) return null;
  if (type === 'zone') return { entity, vars: { title: entity.label, zone: entity.label } };
  if (type === 'occasion') return { entity, vars: { title: entity.label, occasion: entity.label } };
  if (type === 'listing') return { entity, vars: { title: entity.label, page: '' } };

  const { catalog } = await getContainer();
  const allies = await publishedAllies();
  const summary = allies.find((ally) => ally.id === id);
  const profile = summary ? await catalog.getProfile(summary.type, summary.slug) : null;
  if (!summary || !profile) return null;
  const types = await getTranslations({ locale, namespace: 'allyTypes' });
  return {
    entity,
    vars: {
      title: profile.displayName,
      ally_name: profile.displayName,
      ally_type: types(profile.type).toLocaleLowerCase(locale === 'es' ? 'es-MX' : 'en-US'),
      zone: profile.zones[0]?.name ?? '',
      cuisine: profile.cuisines[0] ? pickLocalized(profile.cuisines[0].name, locale) : '',
      price_from: profile.priceRange ? formatMoney(profile.priceRange.from, locale) : '',
      excerpt: pickLocalized(profile.headline, locale),
    },
  };
}
