import type { AllyType, DishCategory } from '@/domain/ally/ally-type';
import type { PackageInclusion } from '@/domain/catalog/package-inclusions';
import type { PriceTier } from '@/domain/pricing/price-tier';
import type { Money } from '@/domain/shared/money';
import type { AllyId, LocalizedText, ZoneId } from '@/domain/shared/types';

export interface ZoneSummary {
  readonly id: ZoneId;
  readonly slug: string;
  readonly name: string;
}

export interface CuisineSummary {
  readonly id: string;
  readonly slug: string;
  readonly name: LocalizedText;
}

export interface RatingSummary {
  readonly average: number;
  readonly count: number;
}

/** Tarjeta del catálogo (RF-01). */
export interface AllyListItem {
  readonly id: AllyId;
  readonly slug: string;
  readonly type: AllyType;
  readonly displayName: string;
  readonly headline: LocalizedText;
  readonly avatarPath: string | null;
  readonly zones: readonly ZoneSummary[];
  readonly cuisines: readonly CuisineSummary[];
  readonly rating: RatingSummary | null;
  /** Rango "desde $X hasta $Y" por persona, de los paquetes activos. */
  readonly priceRange: { readonly from: Money; readonly to: Money } | null;
  /**
   * Total estimado para los invitados del filtro (P-01): del paquete más barato al más caro que admiten a ese grupo, con el
   * escalón que les toca. Lo calcula la API; `null` sin filtro de invitados (y siempre en el perfil).
   */
  readonly guestEstimate: {
    readonly guests: number;
    readonly from: Money;
    readonly to: Money;
  } | null;
}

export interface CatalogFilters {
  readonly type?: AllyType;
  readonly zoneSlug?: string;
  readonly cuisineSlug?: string;
  /** Solo aliados con un paquete activo que admita este número de invitados. */
  readonly guests?: number;
  /** Fecha local (YYYY-MM-DD): excluye a quien no trabaja ese día o la bloqueó. */
  readonly date?: string;
  readonly minPricePerPerson?: Money;
  readonly maxPricePerPerson?: Money;
  readonly excludeAllyId?: AllyId;
  readonly limit?: number;
  readonly offset?: number;
}

export interface DishView {
  readonly id: string;
  readonly category: DishCategory;
  readonly name: LocalizedText;
  readonly description: LocalizedText;
  readonly photoPath: string | null;
}

export interface CourseView {
  readonly id: string;
  readonly position: number;
  readonly name: LocalizedText;
  readonly mode: 'all_included' | 'choose_n';
  readonly chooseCount: number | null;
  readonly dishes: readonly DishView[];
}

export interface PackageView {
  readonly id: string;
  readonly name: LocalizedText;
  readonly description: LocalizedText;
  readonly pairing: LocalizedText | null;
  readonly includedEquipment: LocalizedText | null;
  readonly durationMinutes: number;
  readonly minGuests: number;
  readonly maxGuests: number;
  readonly photoPath: string | null;
  readonly courses: readonly CourseView[];
  readonly tiers: readonly PriceTier[];
  /** «Qué incluye / qué no» (P-01): todos los conceptos de la lista cerrada, en orden. */
  readonly inclusions: readonly PackageInclusion[];
  /** Nota libre del aliado sobre lo que incluye; `null` si no escribió nada. */
  readonly inclusionsNote: LocalizedText | null;
}

export interface ReviewView {
  readonly rating: number;
  readonly comment: string | null;
  /** Nombre de pila e inicial del apellido. */
  readonly reviewerName: string;
  readonly createdAt: Date;
}

/** Puntos de la verificación que se muestran en el perfil (P-02), en este orden. */
export const VERIFICATION_CHECKS = [
  'identity',
  'address',
  'tax_ids',
  'experience',
  'payout_account',
] as const;
export type VerificationCheck = (typeof VERIFICATION_CHECKS)[number];

/** Qué se verificó del aliado (P-02): solo lo respaldado por evidencia y la fecha de revisión; nunca el dato. */
export interface ProfileVerification {
  /** Aprobación de su solicitud por el equipo. */
  readonly reviewedAt: Date | null;
  readonly checks: readonly VerificationCheck[];
}

/** Perfil público del aliado (RF-03). */
export interface AllyProfileView extends AllyListItem {
  readonly bio: LocalizedText;
  readonly experienceYears: number;
  readonly languages: readonly string[];
  readonly galleryPaths: readonly string[];
  readonly packages: readonly PackageView[];
  readonly reviews: readonly ReviewView[];
  readonly verification: ProfileVerification;
}

/** Lado de lectura del catálogo. */
export interface CatalogReader {
  search(filters: CatalogFilters): Promise<readonly AllyListItem[]>;
  getProfile(type: AllyType, slug: string): Promise<AllyProfileView | null>;
  /** Slugs y tipos de todos los aliados aprobados (sitemap y generación estática). */
  listPublicSlugs(): Promise<
    ReadonlyArray<{ readonly type: AllyType; readonly slug: string; readonly updatedAt: Date }>
  >;
  listZones(): Promise<readonly ZoneSummary[]>;
  listCuisines(): Promise<readonly CuisineSummary[]>;
}
