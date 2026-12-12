import type { AllyType, DishCategory } from '@/domain/ally/ally-type';
import type { AllyStatus } from '@/domain/ally/ally-profile';
import type { WeeklyWindow } from '@/domain/catalog/availability';
import type { CourseMode } from '@/domain/catalog/menu-package';
import type { PackageInclusion } from '@/domain/catalog/package-inclusions';
import type { PriceGuideline } from '@/domain/pricing/price-guideline';
import type { AllyId, Locale, LocalizedText, UserId } from '@/domain/shared/types';

export interface StudioDish {
  readonly id: string;
  readonly category: DishCategory;
  readonly name: LocalizedText;
  readonly description: LocalizedText;
  readonly photoPath: string | null;
}

export interface StudioCourse {
  readonly position: number;
  readonly name: LocalizedText;
  readonly mode: CourseMode;
  readonly chooseCount: number | null;
  readonly dishIds: readonly string[];
}

export interface StudioPackage {
  readonly id: string;
  readonly position: number;
  readonly name: LocalizedText;
  readonly description: LocalizedText;
  readonly pairing: LocalizedText;
  readonly includedEquipment: LocalizedText;
  readonly durationMinutes: number;
  readonly minGuests: number;
  readonly maxGuests: number;
  readonly photoPath: string | null;
  /** Ya tiene reservas: al editarlo se crea una versión nueva y la anterior se conserva. */
  readonly hasBookings: boolean;
  readonly courses: readonly StudioCourse[];
  readonly tiers: ReadonlyArray<{
    readonly minGuests: number;
    readonly maxGuests: number;
    readonly priceCents: number;
  }>;
  /** «Qué incluye / qué no» (P-01): todos los conceptos de la lista cerrada, en orden. */
  readonly inclusions: readonly PackageInclusion[];
  /** Nota libre sobre lo que incluye (vacía = sin nota). */
  readonly inclusionsNote: LocalizedText;
}

/** Todo lo que el aliado edita en su panel. */
export interface StudioView {
  readonly allyId: AllyId;
  readonly userId: UserId;
  readonly type: AllyType;
  readonly slug: string;
  readonly displayName: string;
  readonly status: AllyStatus;
  readonly publishedAt: Date | null;
  readonly reviewNote: string | null;
  readonly sourceLocale: Locale;
  readonly headline: LocalizedText;
  readonly bio: LocalizedText;
  readonly experienceYears: number;
  readonly languages: readonly string[];
  readonly transport: string | null;
  readonly certifications: string | null;
  readonly specialConditions: string | null;
  readonly maxEventsPerWeek: number;
  readonly avatarPath: string | null;
  readonly galleryPaths: readonly string[];
  /** CLABE completa; la pantalla solo muestra los últimos dígitos. */
  readonly clabe: string | null;
  readonly zoneIds: readonly string[];
  readonly cuisineIds: readonly string[];
  readonly dishes: readonly StudioDish[];
  readonly packages: readonly StudioPackage[];
  readonly windows: readonly WeeklyWindow[];
  readonly blockedDates: readonly string[];
  /** Rangos sugeridos por ChefConnectMX para este tipo de aliado (solo referencia). */
  readonly guidelines: readonly PriceGuideline[];
}
