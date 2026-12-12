import type {
  AllyListItem,
  AllyProfileView,
  CatalogFilters,
  CatalogReader,
  CuisineSummary,
  ZoneSummary,
} from '@/application/read-models/catalog';
import type { AllyType } from '@/domain/ally/ally-type';
import type { ApiClient } from './api-client';
import { reviveAllyListItem, reviveAllyProfileView, revivePublicSlug, type Json } from './revive';

/** Catálogo público (RF-01, RF-03) leído de la API. Son endpoints públicos: no se envía el token. */
export class ApiCatalogReader implements CatalogReader {
  constructor(private readonly client: ApiClient) {}

  async search(filters: CatalogFilters): Promise<readonly AllyListItem[]> {
    const data = await this.client.read<Json<AllyListItem>[]>('/catalog/allies', {
      auth: 'none',
      query: {
        type: filters.type,
        zoneSlug: filters.zoneSlug,
        cuisineSlug: filters.cuisineSlug,
        guests: filters.guests,
        date: filters.date,
        minPricePerPerson: filters.minPricePerPerson?.cents,
        maxPricePerPerson: filters.maxPricePerPerson?.cents,
        excludeAllyId: filters.excludeAllyId,
        limit: filters.limit,
        offset: filters.offset,
      },
    });
    return data.map(reviveAllyListItem);
  }

  async getProfile(type: AllyType, slug: string): Promise<AllyProfileView | null> {
    const data = await this.client.readOrNull<Json<AllyProfileView>>(
      `/catalog/allies/${encodeURIComponent(type)}/${encodeURIComponent(slug)}`,
      { auth: 'none' },
    );
    return data ? reviveAllyProfileView(data) : null;
  }

  async listPublicSlugs() {
    const data = await this.client.read<Array<{ type: string; slug: string; updatedAt: string }>>(
      '/catalog/slugs',
      { auth: 'none' },
    );
    return data.map(revivePublicSlug);
  }

  async listZones(): Promise<readonly ZoneSummary[]> {
    return this.client.read<ZoneSummary[]>('/catalog/zones', { auth: 'none' });
  }

  async listCuisines(): Promise<readonly CuisineSummary[]> {
    return this.client.read<Json<CuisineSummary>[]>('/catalog/cuisines', { auth: 'none' });
  }
}
