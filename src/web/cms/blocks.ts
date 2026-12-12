import { z } from 'zod';
import { PHOTOS, type PhotoKey } from '@/components/site/photos';
import type { IconName } from '@/components/site/icons';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import { CMS_LIMITS } from './catalog';
import { ANCHOR, isEmbedAllowed, isSafeHref } from './paths';

/**
 * Esquema de las props de cada bloque del builder (lo que se guarda en `content.puck.content[].props`). Lo usan:
 *  - el BFF (Server Actions), para validar con zod antes de mandar el contenido a la API;
 *  - el render público y el editor, para leer las props con valores por omisión seguros.
 *
 * Reglas del contrato (API-CMS §1.1–1.2): enlaces solo https/mailto/tel/relativos (propiedades `href`, `src`…), medios por
 * `mediaId`, textos ≤ 5 000 caracteres y texto enriquecido (`body`, `items[].answer`) ≤ 60 000.
 */

// Listas cerradas de las secciones (F1). Se repiten aquí como valores para que este módulo no cargue componentes.
export const BACKGROUNDS = ['night', 'charcoal', 'graphite', 'cream', 'bone'] as const;
export const SPACINGS = ['none', 's', 'm', 'l'] as const;
export const WIDTHS = ['text', 'wide', 'bleed'] as const;
export const ANIMATIONS = ['none', 'appear', 'slide'] as const;
/** Fotos del registro de la marca (`src/components/site/photos.ts`): crece solo cuando se agregan claves allí. */
export const BRAND_PHOTO_KEYS = Object.keys(PHOTOS) as PhotoKey[];
export const isBrandPhotoKey = (value: unknown): value is PhotoKey =>
  typeof value === 'string' && Object.hasOwn(PHOTOS, value);
export const ICON_NAMES = [
  'chef',
  'cocktail',
  'wine',
  'shield',
  'verified',
  'calendar',
  'card',
  'star',
  'map',
  'message',
  'camera',
  'price',
  'clock',
  'id',
  'home',
  'file',
  'bank',
  'users',
  'sparkles',
  'refresh',
  'alert',
  'dinner',
  'coins',
  'scale',
  'gift',
] as const satisfies readonly IconName[];

const text = (max: number = CMS_LIMITS.maxStringLength) => z.string().max(max);
const richText = z.string().max(CMS_LIMITS.maxRichTextLength);
const href = z
  .string()
  .max(2000)
  .refine((value) => isSafeHref(value), { message: 'unsafe_url' });

/** Enlace `{ label, href }`: ruta del sitio sin idioma (`/allies`), https, mailto o tel. */
export const linkSchema = z.object({ label: text(200).optional(), href: href.optional() });
export type CmsLink = z.infer<typeof linkSchema>;

/**
 * Imagen: un medio de la biblioteca (`mediaId`) o una de las fotos propias de la marca (`photo`), con su texto alternativo
 * (vacío = decorativa). Sin ninguna de las dos, la sección usa el marco de marca.
 */
export const imageSchema = z
  .object({
    mediaId: z.string().max(64).nullable().optional(),
    alt: text(300).optional(),
    photo: z
      .string()
      .refine((value) => isBrandPhotoKey(value), { message: 'unknown_photo' })
      .nullable()
      .optional(),
  })
  .nullable();
export type CmsImage = z.infer<typeof imageSchema>;

/** Controles comunes (docs/PLAN-PLATAFORMA-PREMIUM.md §5): variantes finitas, nunca CSS libre. */
const style = {
  background: z.enum(BACKGROUNDS).optional(),
  spacing: z.enum(SPACINGS).optional(),
  animation: z.enum(ANIMATIONS).optional(),
  /** Ancla (`#nuestra-historia`). */
  anchor: z
    .string()
    .max(64)
    .refine((value) => value === '' || ANCHOR.test(value), { message: 'invalid_anchor' })
    .optional(),
  /** Filete superior. */
  ruleTop: z.boolean().optional(),
  hideMobile: z.boolean().optional(),
  hideTablet: z.boolean().optional(),
};
const width = { width: z.enum(WIDTHS).optional() };
const heading = {
  label: text(120).optional(),
  /** Numeral de la columna de índice ("01"). */
  index: text(8).optional(),
  title: text(300).optional(),
  intro: text(1000).optional(),
};

const textItem = z.object({ text: text(400).optional() });
const titledItem = z.object({
  title: text(200).optional(),
  text: text(1200).optional(),
  icon: z.enum(ICON_NAMES).nullable().optional(),
  image: imageSchema.optional(),
  link: linkSchema.optional(),
});

const id = { id: z.string().min(1).max(100) };

export const BLOCK_SCHEMAS = {
  Hero: z.object({
    ...id,
    eyebrow: text(120).optional(),
    title: text(300).optional(),
    subtitle: text(400).optional(),
    primaryCta: linkSchema.optional(),
    secondaryCta: linkSchema.optional(),
    image: imageSchema.optional(),
    facts: z.array(textItem).max(3).optional(),
    /** Lista de zonas del catálogo bajo la franja (dinámica). */
    showZones: z.boolean().optional(),
    zonesLabel: text(80).optional(),
    scrub: z.boolean().optional(),
    hideMobile: style.hideMobile,
    hideTablet: style.hideTablet,
  }),
  EditorialHero: z.object({
    ...id,
    label: text(120).optional(),
    title: text(300).optional(),
    intro: text(1000).optional(),
    background: z.enum(['night', 'charcoal', 'cream']).optional(),
    imageLayout: z.enum(['arch', 'band', 'none']).optional(),
    image: imageSchema.optional(),
    primaryCta: linkSchema.optional(),
    secondaryCta: linkSchema.optional(),
    anchor: style.anchor,
    hideMobile: style.hideMobile,
    hideTablet: style.hideTablet,
  }),
  Statement: z.object({
    ...id,
    label: text(120).optional(),
    index: text(8).optional(),
    text: text(1500).optional(),
    figures: z
      .array(z.object({ value: text(20).optional(), label: text(120).optional() }))
      .max(4)
      .optional(),
    cta: linkSchema.optional(),
    ...style,
  }),
  TextImage: z.object({
    ...id,
    label: text(120).optional(),
    title: text(300).optional(),
    body: richText.optional(),
    bullets: z.array(textItem).max(8).optional(),
    primaryCta: linkSchema.optional(),
    secondaryCta: linkSchema.optional(),
    image: imageSchema.optional(),
    secondaryImage: imageSchema.optional(),
    imageSide: z.enum(['right', 'left']).optional(),
    ratio: z.enum(['4/5', '3/2', '1/1', '5/4']).optional(),
    arch: z.boolean().optional(),
    offset: z.boolean().optional(),
    ...style,
  }),
  RichText: z.object({
    ...id,
    label: text(120).optional(),
    title: text(300).optional(),
    body: richText.optional(),
    ...style,
    ...width,
  }),
  Steps: z.object({
    ...id,
    ...heading,
    steps: z.array(titledItem).max(5).optional(),
    closing: text(400).optional(),
    cta: linkSchema.optional(),
    layout: z.enum(['sticky', 'columns']).optional(),
    ...style,
  }),
  Cards: z.object({
    ...id,
    ...heading,
    items: z.array(titledItem).max(6).optional(),
    layout: z.enum(['columns', 'panels']).optional(),
    columns: z.enum(['auto', '2', '3', '4']).optional(),
    cta: linkSchema.optional(),
    ...style,
  }),
  Gallery: z.object({
    ...id,
    label: text(120).optional(),
    index: text(8).optional(),
    title: text(300).optional(),
    railLabel: text(200).optional(),
    images: z
      .array(z.object({ image: imageSchema.optional() }))
      .max(24)
      .optional(),
    layout: z.enum(['rail', 'mosaic']).optional(),
    ...style,
  }),
  FeaturedAllies: z.object({
    ...id,
    ...heading,
    /** Consulta (los aliados se leen del catálogo al pintar). */
    allyType: z.enum(['any', ...ALLY_TYPES]).optional(),
    zone: text(80).optional(),
    limit: z.number().int().min(1).max(12).optional(),
    layout: z.enum(['editorial', 'grid']).optional(),
    emptyText: text(400).optional(),
    cta: linkSchema.optional(),
    ...style,
  }),
  Zones: z.object({ ...id, ...heading, cta: linkSchema.optional(), ...style }),
  Occasions: z.object({ ...id, ...heading, ...style }),
  Reviews: z.object({
    ...id,
    ...heading,
    limit: z.number().int().min(1).max(6).optional(),
    emptyTitle: text(300).optional(),
    emptyIntro: text(1000).optional(),
    ...style,
  }),
  Faq: z.object({
    ...id,
    ...heading,
    items: z
      .array(z.object({ question: text(400).optional(), answer: richText.optional() }))
      .max(40)
      .optional(),
    layout: z.enum(['split', 'stacked']).optional(),
    /** Datos estructurados `FAQPage` (uno por página). */
    schema: z.boolean().optional(),
    cta: linkSchema.optional(),
    ...style,
  }),
  Trust: z.object({
    ...id,
    ...heading,
    items: z.array(titledItem).max(4).optional(),
    cta: linkSchema.optional(),
    note: text(400).optional(),
    ...style,
  }),
  Cta: z.object({
    ...id,
    label: text(120).optional(),
    title: text(300).optional(),
    text: text(1000).optional(),
    primary: linkSchema.optional(),
    secondary: linkSchema.optional(),
    /** `none`: sin imagen · `frame`: marco de marca · `photo`: la imagen elegida. */
    imageMode: z.enum(['none', 'frame', 'photo']).optional(),
    image: imageSchema.optional(),
    note: text(300).optional(),
    ...style,
  }),
  ImageBand: z.object({
    ...id,
    image: imageSchema.optional(),
    text: text(400).optional(),
    caption: text(120).optional(),
    ratio: z.enum(['21/9', '16/9']).optional(),
    animation: style.animation,
    anchor: style.anchor,
    hideMobile: style.hideMobile,
    hideTablet: style.hideTablet,
  }),
  Embed: z.object({
    ...id,
    /** Nombre accesible del marco ("Mapa de Sayulita"). */
    title: text(200).optional(),
    /** Solo YouTube sin cookies o Google Maps por https. */
    src: z
      .string()
      .max(2000)
      .refine((value) => value === '' || (isSafeHref(value) && isEmbedAllowed(value)), {
        message: 'embed_not_allowed',
      })
      .optional(),
    ratio: z.enum(['16/9', '4/3', '1/1']).optional(),
    caption: text(300).optional(),
    ...style,
    ...width,
  }),
  Divider: z.object({
    ...id,
    label: text(120).optional(),
    background: style.background,
    spacing: style.spacing,
    animation: style.animation,
    hideMobile: style.hideMobile,
    hideTablet: style.hideTablet,
  }),
} as const;

/**
 * Campos que guardan HTML y se pintan como HTML (saneado): deben ser exactamente los `richText` de `shared/cms-blocks.json`
 * (la API los sanea al guardar y les permite 60 000 caracteres). Prueba de contrato en `contract.test.ts`.
 */
export const RICH_TEXT_FIELDS: Readonly<
  Partial<Record<keyof typeof BLOCK_SCHEMAS, readonly string[]>>
> = {
  TextImage: ['body'],
  RichText: ['body'],
  Faq: ['items[].answer'],
};

export type CmsBlockType = keyof typeof BLOCK_SCHEMAS;
export type BlockProps<T extends CmsBlockType> = z.infer<(typeof BLOCK_SCHEMAS)[T]>;
export type AnyBlockProps = { [T in CmsBlockType]: BlockProps<T> }[CmsBlockType];

export const isBlockType = (type: string): type is CmsBlockType => type in BLOCK_SCHEMAS;

/** Lee las props de un bloque para pintarlo: si algo no cumple el esquema, se pinta sin esa parte (nunca se cae). */
export function readBlockProps<T extends CmsBlockType>(
  type: T,
  props: unknown,
): BlockProps<T> | null {
  const parsed = BLOCK_SCHEMAS[type].safeParse(props);
  if (parsed.success) return parsed.data as BlockProps<T>;
  // Respaldo tolerante: se descartan solo las claves inválidas.
  if (typeof props !== 'object' || props === null) return null;
  const shape = BLOCK_SCHEMAS[type].shape as Record<string, z.ZodType>;
  const clean: Record<string, unknown> = {};
  for (const [key, value] of Object.entries(props)) {
    const field = shape[key];
    if (field && field.safeParse(value).success) clean[key] = value;
  }
  const retry = BLOCK_SCHEMAS[type].safeParse(clean);
  return retry.success ? (retry.data as BlockProps<T>) : null;
}
