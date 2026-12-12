/**
 * `robots.txt` y `llms.txt` del sitio a partir de los ajustes SEO (`robotsTxt`, `llmsTxt` de `GET /seo/settings`).
 *
 * `robotsTxt` admite dos usos:
 *  - **reglas propias** (sin `User-agent`): se agregan al grupo `User-agent: *` por defecto (`Disallow: /tmp/`…);
 *  - **archivo completo** (con algún `User-agent:`): reemplaza las reglas por defecto.
 * En ambos casos se agrega la línea `Sitemap:` si no viene.
 */

/** Rutas que nunca conviene indexar: API, herramientas de desarrollo, paneles, reservas y cuentas. */
export const DEFAULT_DISALLOW = [
  '/api/',
  '/dev/',
  '/*/admin',
  '/*/ally/',
  '/*/bookings',
  '/*/login',
  '/*/register',
  '/*/forgot-password',
  '/*/reset-password',
] as const;

const clean = (text: string): string =>
  text
    .replace(/\r\n?/g, '\n')
    .split('\n')
    .map((line) => line.trimEnd())
    .join('\n')
    .trim();

export function buildRobotsTxt(custom: string | null | undefined, siteUrl: string): string {
  const own = clean(custom ?? '');
  const sitemapLine = `Sitemap: ${siteUrl}/sitemap.xml`;
  const defaults = [
    'User-agent: *',
    'Allow: /',
    ...DEFAULT_DISALLOW.map((path) => `Disallow: ${path}`),
  ];

  const body = /^\s*user-agent\s*:/im.test(own)
    ? own
    : [...defaults, ...(own ? [own] : [])].join('\n');
  const withSitemap = /^\s*sitemap\s*:/im.test(body) ? body : `${body}\n\n${sitemapLine}`;
  return `${withSitemap}\n`;
}

export interface LlmsDefaults {
  readonly siteName: string;
  readonly description: string;
  readonly sections: ReadonlyArray<{
    readonly title: string;
    readonly links: ReadonlyArray<{
      readonly label: string;
      readonly url: string;
      readonly note?: string;
    }>;
  }>;
}

/**
 * `llms.txt` (propuesta llmstxt.org): el texto de los ajustes si existe; si no, uno generado con el nombre del sitio,
 * su descripción y las páginas principales en Markdown.
 */
export function buildLlmsTxt(custom: string | null | undefined, defaults: LlmsDefaults): string {
  const own = clean(custom ?? '');
  if (own) return `${own}\n`;
  const lines = [`# ${defaults.siteName}`, '', `> ${defaults.description}`];
  for (const section of defaults.sections) {
    lines.push('', `## ${section.title}`, '');
    for (const link of section.links) {
      lines.push(`- [${link.label}](${link.url})${link.note ? `: ${link.note}` : ''}`);
    }
  }
  return `${lines.join('\n')}\n`;
}
