import type { CmsMediaRef, CmsPuckData } from '@/application/read-models/cms';
import { PHOTOS } from '@/components/site/photos';
import type {
  SeoDocument,
  SeoDocumentImage,
  SeoDocumentLink,
  SeoTextBlock,
} from '@/domain/seo/document';
import type { Locale } from '@/domain/shared/types';
import { isBrandPhotoKey, readBlockProps, type CmsImage, type CmsLink } from './blocks';
import { blocksOf } from './content';
import { isInternalHref } from './paths';
import { decodeEntities, sanitizeRichText } from './sanitize';

/**
 * Convierte el contenido de una página del builder (el `Data` de Puck) en el `SeoDocument` que analiza el módulo SEO:
 * texto en orden de lectura (los títulos de sección son encabezados: H1 el del héroe, H2 los de sección, H3 los de sus
 * elementos), el texto enriquecido pasado a texto, las imágenes con su `alt` y los enlaces con su atributo interno/externo.
 * Los bloques dinámicos aportan su título y entradilla (sus datos son del catálogo, no de la página).
 */
export interface SeoDocumentMeta {
  readonly locale: Locale;
  /** Ruta pública con prefijo (`/es/nosotros`). */
  readonly path: string;
  readonly seoTitle: string;
  readonly metaDescription: string;
  readonly focusKeyphrase: string | null;
  readonly relatedKeyphrases: readonly string[];
  readonly cornerstone: boolean;
  /** Hosts propios (el del sitio): un enlace absoluto a ellos cuenta como interno. */
  readonly siteHosts: readonly string[];
  readonly media: Readonly<Record<string, CmsMediaRef>>;
  readonly mediaBaseUrl: string | null;
}

const clean = (html: string): string =>
  decodeEntities(html.replace(/<br\s*\/?>/gi, ' ').replace(/<[^>]*>/g, ''))
    .replace(/\s+/g, ' ')
    .trim();

const BLOCK_TAG = /<(h[1-6]|p|li|blockquote|pre)\b[^>]*>([\s\S]*?)<\/\1>/gi;
const ANCHOR = /<a\b([^>]*)>([\s\S]*?)<\/a>/gi;
const attribute = (attrs: string, name: string): string | null =>
  new RegExp(`\\b${name}="([^"]*)"`, 'i').exec(attrs)?.[1] ?? null;

class Builder {
  readonly blocks: SeoTextBlock[] = [];
  readonly images: SeoDocumentImage[] = [];
  readonly links: SeoDocumentLink[] = [];

  constructor(private readonly meta: SeoDocumentMeta) {}

  heading(level: 1 | 2 | 3 | 4 | 5 | 6, text: string | undefined) {
    const value = text?.trim();
    if (value) this.blocks.push({ kind: 'heading', level, text: value });
  }

  paragraph(text: string | undefined) {
    const value = text?.trim();
    if (value) this.blocks.push({ kind: 'paragraph', text: value });
  }

  listItem(text: string | undefined) {
    const value = text?.trim();
    if (value) this.blocks.push({ kind: 'listItem', text: value });
  }

  quote(text: string | undefined) {
    const value = text?.trim();
    if (value) this.blocks.push({ kind: 'quote', text: value });
  }

  link(href: string | undefined, text: string | undefined, nofollow = false) {
    const value = href?.trim();
    if (!value) return;
    this.links.push({
      href: value,
      text: text?.trim() ?? '',
      internal: isInternalHref(value, this.meta.siteHosts),
      nofollow,
    });
  }

  cta(link: CmsLink | undefined) {
    this.link(link?.href, link?.label);
  }

  image(value: CmsImage | undefined) {
    if (!value) return;
    if (isBrandPhotoKey(value.photo)) {
      const src = PHOTOS[value.photo].src as unknown;
      this.images.push({
        alt: value.alt?.trim() ?? '',
        src: typeof src === 'string' ? src : ((src as { src?: string }).src ?? ''),
      });
      return;
    }
    if (!value.mediaId) return;
    const ref = this.meta.media[value.mediaId];
    const alt = value.alt?.trim() || ref?.alt?.trim() || '';
    const src = ref && this.meta.mediaBaseUrl ? `${this.meta.mediaBaseUrl}/${ref.path}` : '';
    this.images.push({ alt, src });
  }

  /** HTML del texto enriquecido (saneado) → encabezados, párrafos, elementos de lista, citas y enlaces. */
  html(html: string | undefined, headingShift = 0) {
    if (!html) return;
    const safe = sanitizeRichText(html);
    for (const match of safe.matchAll(BLOCK_TAG)) {
      const tag = match[1]!.toLowerCase();
      const text = clean(match[2] ?? '');
      if (tag.startsWith('h')) {
        const level = Math.min(6, Number(tag[1]) + headingShift) as 2 | 3 | 4 | 5 | 6;
        this.heading(level, text);
      } else if (tag === 'li') this.listItem(text);
      else if (tag === 'blockquote') this.quote(text);
      else this.paragraph(text);
    }
    for (const match of safe.matchAll(ANCHOR)) {
      const attrs = match[1] ?? '';
      const rel = attribute(attrs, 'rel') ?? '';
      this.link(
        attribute(attrs, 'href') ?? undefined,
        clean(match[2] ?? ''),
        /\bnofollow\b/i.test(rel),
      );
    }
  }

  titled(
    items:
      readonly { title?: string; text?: string; image?: CmsImage; link?: CmsLink }[] | undefined,
  ) {
    for (const item of items ?? []) {
      this.heading(3, item.title);
      this.paragraph(item.text);
      this.image(item.image ?? undefined);
      this.cta(item.link);
    }
  }
}

export function toSeoDocument(data: CmsPuckData, meta: SeoDocumentMeta): SeoDocument {
  const out = new Builder(meta);
  for (const block of blocksOf(data)) {
    switch (block.type) {
      case 'Hero': {
        const p = readBlockProps('Hero', block.props);
        if (!p) break;
        out.paragraph(p.eyebrow);
        out.heading(1, p.title);
        out.paragraph(p.subtitle);
        for (const fact of p.facts ?? []) out.listItem(fact.text);
        out.cta(p.primaryCta);
        out.cta(p.secondaryCta);
        out.image(p.image ?? undefined);
        break;
      }
      case 'EditorialHero': {
        const p = readBlockProps('EditorialHero', block.props);
        if (!p) break;
        out.paragraph(p.label);
        out.heading(1, p.title);
        out.paragraph(p.intro);
        out.cta(p.primaryCta);
        out.cta(p.secondaryCta);
        out.image(p.image ?? undefined);
        break;
      }
      case 'Statement': {
        const p = readBlockProps('Statement', block.props);
        if (!p) break;
        out.paragraph(p.text);
        for (const figure of p.figures ?? []) {
          out.listItem([figure.value, figure.label].filter(Boolean).join(' '));
        }
        out.cta(p.cta);
        break;
      }
      case 'TextImage': {
        const p = readBlockProps('TextImage', block.props);
        if (!p) break;
        out.heading(2, p.title);
        out.html(p.body, 1);
        for (const bullet of p.bullets ?? []) out.listItem(bullet.text);
        out.cta(p.primaryCta);
        out.cta(p.secondaryCta);
        out.image(p.image ?? undefined);
        out.image(p.secondaryImage ?? undefined);
        break;
      }
      case 'RichText': {
        const p = readBlockProps('RichText', block.props);
        if (!p) break;
        out.heading(2, p.title);
        out.html(p.body, p.title ? 1 : 0);
        break;
      }
      case 'Steps': {
        const p = readBlockProps('Steps', block.props);
        if (!p) break;
        out.heading(2, p.title);
        out.paragraph(p.intro);
        out.titled(p.steps?.map((step) => ({ ...step, image: step.image ?? undefined })));
        out.paragraph(p.closing);
        out.cta(p.cta);
        break;
      }
      case 'Cards':
      case 'Trust': {
        const p = readBlockProps(block.type, block.props);
        if (!p) break;
        out.heading(2, p.title);
        out.paragraph(p.intro);
        out.titled(p.items?.map((item) => ({ ...item, image: item.image ?? undefined })));
        if ('note' in p) out.paragraph(p.note);
        out.cta(p.cta);
        break;
      }
      case 'Gallery': {
        const p = readBlockProps('Gallery', block.props);
        if (!p) break;
        out.heading(2, p.title);
        for (const item of p.images ?? []) out.image(item.image ?? undefined);
        break;
      }
      case 'FeaturedAllies':
      case 'Zones':
      case 'Occasions':
      case 'Reviews': {
        const p = readBlockProps(block.type, block.props);
        if (!p) break;
        out.heading(2, p.title);
        out.paragraph(p.intro);
        if ('cta' in p) out.cta(p.cta);
        break;
      }
      case 'Faq': {
        const p = readBlockProps('Faq', block.props);
        if (!p) break;
        out.heading(2, p.title);
        out.paragraph(p.intro);
        for (const item of p.items ?? []) {
          out.heading(3, item.question);
          out.html(item.answer, 2);
        }
        out.cta(p.cta);
        break;
      }
      case 'Cta': {
        const p = readBlockProps('Cta', block.props);
        if (!p) break;
        out.heading(2, p.title);
        out.paragraph(p.text);
        out.cta(p.primary);
        out.cta(p.secondary);
        out.paragraph(p.note);
        if (p.imageMode === 'photo') out.image(p.image ?? undefined);
        break;
      }
      case 'ImageBand': {
        const p = readBlockProps('ImageBand', block.props);
        if (!p) break;
        out.quote(p.text);
        out.image(p.image ?? undefined);
        break;
      }
      case 'Embed': {
        const p = readBlockProps('Embed', block.props);
        if (!p) break;
        out.paragraph(p.caption);
        break;
      }
    }
  }
  return {
    locale: meta.locale,
    path: meta.path,
    seoTitle: meta.seoTitle,
    metaDescription: meta.metaDescription,
    focusKeyphrase: meta.focusKeyphrase,
    relatedKeyphrases: meta.relatedKeyphrases,
    cornerstone: meta.cornerstone,
    blocks: out.blocks,
    images: out.images,
    links: out.links,
  };
}
