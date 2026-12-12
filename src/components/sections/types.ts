import type { ReactNode } from 'react';
import type { IconName } from '@/components/site/icons';
import type { ImageRef } from '@/components/site/photo';

export type { ImageRef } from '@/components/site/photo';
export type { AllyCardData } from '@/components/site/ally-card';
export type { IconName } from '@/components/site/icons';

/** Llamado a la acción. `href`: ruta del sitio sin idioma (`/allies`), URL externa, `mailto:`, `tel:` o ancla. */
export interface CtaLink {
  readonly label: string;
  readonly href: string;
}

/** Elemento de lista con título y texto (pasos, pilares, tarjetas). */
export interface TitledItem {
  readonly title: string;
  readonly text: string;
  /** Enlace opcional al pie del elemento. */
  readonly link?: CtaLink;
  /** Imagen opcional (pasos con imagen pegajosa, paneles). */
  readonly image?: ImageRef | null;
  /** Icono de línea del catálogo cerrado (tarjetas, pilares, paneles sin foto). */
  readonly icon?: IconName;
}

/** Pregunta frecuente. La respuesta es texto plano (párrafos separados por línea en blanco). */
export interface FaqItem {
  readonly question: string;
  readonly answer: string;
  /**
   * Respuesta ya pintada (texto enriquecido del builder, saneado al pintar). Si viene, se muestra en lugar de `answer`,
   * que sigue siendo el texto plano de los datos estructurados `FAQPage`.
   */
  readonly content?: ReactNode;
}

/** Cifra destacada (solo datos reales: reglas de negocio o conteos del catálogo). */
export interface Figure {
  readonly value: string;
  readonly label: string;
}

/** Reseña real (nunca inventada). */
export interface ReviewItem {
  readonly author: string;
  readonly rating: number;
  readonly text: string;
  /** Contexto opcional: aliado y fecha ya formateados. */
  readonly context?: string;
}

/** Enlace de una lista grande (zonas, ocasiones). */
export interface ListLink {
  readonly label: string;
  readonly href: string;
  /** Texto breve opcional que acompaña al enlace. */
  readonly text?: string;
  readonly image?: ImageRef | null;
}
