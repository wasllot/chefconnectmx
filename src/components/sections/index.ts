/**
 * Secciones reutilizables del sitio público (F1). Son presentacionales: reciben todo por props (la página obtiene los
 * datos) y sus variantes son finitas (fondo, espaciado, ancho, animación), mapeadas a clases ya compiladas. El builder
 * visual (F2, Puck) las envuelve como bloques con estos mismos nombres.
 *
 * Controles comunes (`SectionStyle`): `background` (night · charcoal · graphite · cream · bone), `spacing` (none · s · m
 * · l), `width` (text · wide · bleed, donde aplica), `animation` (none · appear · slide), `id`, `ruleTop`.
 *
 * Reglas para quien las use: solo datos reales (cifras de `rules` o del catálogo, reseñas reales); textos desde
 * `messages/*.json`; imágenes como `ImageRef` (importación estática de `public/photos` o URL) con texto alternativo.
 */
export { Hero, type HeroProps } from './hero';
export { EditorialHero, type EditorialHeroProps } from './editorial-hero';
export { Statement, type StatementProps } from './statement';
export { TextImage, type TextImageProps } from './text-image';
export { RichText, type RichTextProps, type RichBlock } from './rich-text';
export { Steps, type StepsProps } from './steps';
export { Cards, type CardsProps } from './cards';
export { Gallery, type GalleryProps } from './gallery';
export { FeaturedAllies, type FeaturedAlliesProps } from './featured-allies';
export { Zones, type ZonesProps } from './zones';
export { Occasions, type OccasionsProps } from './occasions';
export { Reviews, type ReviewsProps } from './reviews';
export { Faq, type FaqProps } from './faq';
export { Trust, type TrustProps } from './trust';
export { Cta, type CtaProps } from './cta';
export { ImageBand, type ImageBandProps } from './image-band';
export { Divider, type DividerProps } from './divider';
export {
  Section,
  SECTION_ANIMATIONS,
  SECTION_BACKGROUNDS,
  SECTION_SPACINGS,
  SECTION_WIDTHS,
} from './section';
export { SectionHeading } from './section-heading';
export type {
  SectionAnimation,
  SectionBackground,
  SectionSpacing,
  SectionStyle,
  SectionWidth,
} from './section';
export type {
  AllyCardData,
  CtaLink,
  FaqItem,
  Figure,
  IconName,
  ImageRef,
  ListLink,
  ReviewItem,
  TitledItem,
} from './types';
