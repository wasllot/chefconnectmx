import type { CmsBlockData } from '@/application/read-models/cms';
import { DEFAULT_ALLY_LIMIT, allyQueryKey, type AllyQuery } from '@/components/cms/blocks/context';
import { isAllyType } from '@/domain/ally/ally-type';

/** Qué datos dinámicos piden los bloques de una página. */
export interface DynamicNeeds {
  readonly zones: boolean;
  readonly occasions: boolean;
  readonly reviews: number;
  readonly allies: readonly AllyQuery[];
}

/** Recorre los bloques y junta sus consultas (sin repetir). */
export function dynamicNeeds(blocks: readonly CmsBlockData[]): DynamicNeeds {
  let zones = false;
  let occasions = false;
  let reviews = 0;
  const allies = new Map<string, AllyQuery>();
  for (const block of blocks) {
    const props = block.props as Record<string, unknown>;
    if (block.type === 'Zones' || (block.type === 'Hero' && props['showZones'] === true)) {
      zones = true;
    }
    if (block.type === 'Occasions') occasions = true;
    if (block.type === 'Reviews') {
      const limit = typeof props['limit'] === 'number' ? props['limit'] : 3;
      reviews = Math.max(reviews, Math.min(Math.max(limit, 1), 6));
    }
    if (block.type === 'FeaturedAllies') {
      const query: AllyQuery = {
        allyType:
          typeof props['allyType'] === 'string' && isAllyType(props['allyType'])
            ? props['allyType']
            : 'any',
        zone: typeof props['zone'] === 'string' ? props['zone'].trim().slice(0, 80) : '',
        limit:
          typeof props['limit'] === 'number'
            ? Math.min(Math.max(Math.trunc(props['limit']), 1), 12)
            : DEFAULT_ALLY_LIMIT,
      };
      allies.set(allyQueryKey(query), query);
    }
  }
  return { zones, occasions, reviews, allies: [...allies.values()] };
}
