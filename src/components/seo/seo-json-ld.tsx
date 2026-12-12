import type { ResolvedSeo } from '@/application/read-models/seo';
import type { PublicSeoSettings } from '@/application/read-models/seo-admin';
import { getContainer } from '@/infrastructure/container';
import { buildSeoJsonLd } from '@/web/seo/json-ld';
import { jsonLd, mediaUrl, siteUrl } from '@/web/site';

export interface SeoJsonLdProps {
  readonly seo: ResolvedSeo;
  /** Migas de pan con URL absolutas (Inicio › … › la página). Vacío = sin `BreadcrumbList`. */
  readonly breadcrumbs: readonly { readonly name: string; readonly url: string }[];
}

/** Ajustes públicos (organización) para el JSON-LD; `null` si la API no respondió. */
async function organizationSettings(): Promise<PublicSeoSettings | null> {
  try {
    const { seo } = await getContainer();
    return await seo.publicSettings();
  } catch {
    return null;
  }
}

/**
 * JSON-LD de una página o entidad a partir de `seo.schema` (tipo + ajustes manuales) y las migas de pan. Lo montan las
 * páginas del builder (F2) y las de entidades; el módulo SEO (F3) lo implementa: un `@graph` con `WebPage`/`AboutPage`/
 * `ContactPage`/`CollectionPage`/`ProfilePage`/`Service`/`Article`/`Organization` según `schema.type`, `WebSite`, la
 * organización de `GET /seo/settings` y `BreadcrumbList`. El `FAQPage` no va aquí: lo emite el bloque de preguntas
 * frecuentes. Es un componente de servidor.
 *
 * Contrato entre el builder y el módulo SEO: las props no cambian sin acordarlo.
 */
export async function SeoJsonLd({ seo, breadcrumbs }: SeoJsonLdProps) {
  const settings = await organizationSettings();
  const data = buildSeoJsonLd({
    seo,
    breadcrumbs,
    settings,
    siteUrl: siteUrl(),
    mediaUrlFor: mediaUrl,
  });
  return <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: jsonLd(data) }} />;
}
