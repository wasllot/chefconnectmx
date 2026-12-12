/** Tipos nominales: evitan mezclar identificadores de distintas entidades. */
export type Brand<T, B extends string> = T & { readonly __brand: B };

export type UserId = Brand<string, 'UserId'>;
export type AllyId = Brand<string, 'AllyId'>;
export type PackageId = Brand<string, 'PackageId'>;
export type CourseId = Brand<string, 'CourseId'>;
export type DishId = Brand<string, 'DishId'>;
export type ZoneId = Brand<string, 'ZoneId'>;
export type BookingId = Brand<string, 'BookingId'>;

export const LOCALES = ['es', 'en'] as const;
export type Locale = (typeof LOCALES)[number];
export const DEFAULT_LOCALE: Locale = 'es';

export const isLocale = (value: unknown): value is Locale =>
  typeof value === 'string' && (LOCALES as readonly string[]).includes(value);

/** Texto público bilingüe (RF-20): un campo por idioma. */
export interface LocalizedText {
  readonly es: string;
  readonly en: string;
}

/** Elige el texto del idioma pedido; si falta, cae al otro idioma. */
export function pickLocalized(text: LocalizedText, locale: Locale): string {
  const preferred = text[locale];
  if (preferred.trim() !== '') return preferred;
  return text[locale === 'es' ? 'en' : 'es'];
}

/** Quién asume la comisión de Mercado Pago. */
export type GatewayFeeBearer = 'diner' | 'ally' | 'platform';

export const asId = <T extends string>(value: string): Brand<string, T> =>
  value as Brand<string, T>;
