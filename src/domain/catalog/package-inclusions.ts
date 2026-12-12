import type { AllyType } from '../ally/ally-type';

/**
 * Conceptos estándar de «qué incluye / qué no» de un paquete (P-01), en el orden en que se muestran. Lista CERRADA: la misma
 * de la API (`App\Domain\Catalog\PackageInclusion`). «No incluido» = el aliado no lo pone en este paquete (lo aporta el
 * anfitrión o se arregla aparte); la plataforma solo cobra el total del paquete.
 */
export const PACKAGE_INCLUSION_ITEMS = [
  'groceries',
  'onsite_service',
  'kitchen_cleanup',
  'cooking_equipment',
  'tableware',
  'beverages',
  'serving_staff',
  'gratuity',
  'vat',
] as const;
export type PackageInclusionItem = (typeof PACKAGE_INCLUSION_ITEMS)[number];

export interface PackageInclusion {
  readonly item: PackageInclusionItem;
  readonly included: boolean;
}

/** Lo que el aliado marca en el editor: cada concepto, incluido o no. */
export type PackageInclusionMap = Readonly<Record<PackageInclusionItem, boolean>>;

export const isPackageInclusionItem = (value: unknown): value is PackageInclusionItem =>
  typeof value === 'string' && (PACKAGE_INCLUSION_ITEMS as readonly string[]).includes(value);

/**
 * Reparto estándar por tipo de aliado (el mismo que propone la API a un paquete nuevo): compras, servicio en sitio, limpieza y
 * equipo incluidos; bebidas, vajilla, meseros, propina e IVA aparte. En mixología y sommelería la bebida y la cristalería son
 * el servicio.
 */
export function standardInclusions(type: AllyType): PackageInclusionMap {
  const drinks = type !== 'chef';
  return {
    groceries: true,
    onsite_service: true,
    kitchen_cleanup: true,
    cooking_equipment: true,
    tableware: drinks,
    beverages: drinks,
    serving_staff: false,
    gratuity: false,
    vat: false,
  };
}

/**
 * Lista completa y ordenada a partir de lo que mande la API: conceptos desconocidos se ignoran y los que falten cuentan como
 * «no incluido» (lo conservador).
 */
export function normalizeInclusions(
  raw: ReadonlyArray<{ readonly item: string; readonly included: boolean }>,
): readonly PackageInclusion[] {
  const included = new Set(
    raw.filter((entry) => entry.included === true).map((entry) => entry.item),
  );
  return PACKAGE_INCLUSION_ITEMS.map((item) => ({ item, included: included.has(item) }));
}

export const inclusionsToMap = (list: readonly PackageInclusion[]): PackageInclusionMap =>
  Object.fromEntries(
    PACKAGE_INCLUSION_ITEMS.map((item) => [
      item,
      list.some((entry) => entry.item === item && entry.included),
    ]),
  ) as PackageInclusionMap;

/** Divide la lista en lo que sí y lo que no incluye, en orden. */
export function splitInclusions(list: readonly PackageInclusion[]): {
  readonly included: readonly PackageInclusionItem[];
  readonly excluded: readonly PackageInclusionItem[];
} {
  return {
    included: list.filter((entry) => entry.included).map((entry) => entry.item),
    excluded: list.filter((entry) => !entry.included).map((entry) => entry.item),
  };
}
