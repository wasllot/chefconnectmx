import { describe, expect, it } from 'vitest';
import type { ResolvedSeo } from '@/application/read-models/seo';
import type { PublicSeoSettings } from '@/application/read-models/seo-admin';
import { buildSeoJsonLd, itemListJsonLd } from './json-ld';

const SITE = 'https://chefconnectmx.com';

const seo = (type: string, overrides: Record<string, unknown> = {}): ResolvedSeo => ({
  title: 'Chefs privados en Sayulita · ChefConnectMX',
  description: 'Reserva chefs privados verificados en Sayulita.',
  canonical: `${SITE}/es/zones/sayulita`,
  robots: {
    index: true,
    follow: true,
    advanced: {
      noarchive: false,
      nosnippet: false,
      noimageindex: false,
      maxSnippet: null,
      maxImagePreview: null,
      maxVideoPreview: null,
    },
    content: 'index, follow',
  },
  openGraph: {
    title: 'Chefs privados en Sayulita',
    description: 'Reserva…',
    type: 'website',
    url: `${SITE}/es/zones/sayulita`,
    locale: 'es_MX',
    siteName: 'ChefConnectMX',
    image: { path: 'cms/og.jpg', width: 1200, height: 630, alt: null, mediaId: 'm1' },
  },
  twitter: { card: 'summary_large_image', title: 't', description: 'd', image: null },
  alternates: [],
  schema: { type, overrides },
  breadcrumbTitle: 'Sayulita',
  focusKeyphrase: null,
  cornerstone: false,
  sitemapInclude: true,
});

const settings: PublicSeoSettings = {
  siteName: 'ChefConnectMX',
  separator: '·',
  defaultOgImage: null,
  organization: {
    name: 'ChefConnectMX',
    legalName: 'Chef Connect MX S.A. de C.V.',
    url: SITE,
    sameAs: ['https://instagram.com/chefconnectmx'],
    email: 'hola@chefconnectmx.com',
    phone: '+52 322 000 0000',
    logo: { id: 'l1', path: 'cms/logo.png', width: 512, height: 512, alt: null, variants: [] },
  },
  robotsTxt: '',
  llmsTxt: '',
  verification: {},
};

const breadcrumbs = [
  { name: 'Inicio', url: `${SITE}/es` },
  { name: 'Sayulita', url: `${SITE}/es/zones/sayulita` },
];

const build = (type: string, overrides: Record<string, unknown> = {}, crumbs = breadcrumbs) =>
  buildSeoJsonLd({
    seo: seo(type, overrides),
    breadcrumbs: crumbs,
    settings,
    siteUrl: SITE,
    mediaUrlFor: (path) => `https://cdn.test/${path}`,
  }) as { '@context': string; '@graph': Record<string, unknown>[] };

const node = (graph: Record<string, unknown>[], type: string) =>
  graph.find((n) => n['@type'] === type);

describe('buildSeoJsonLd', () => {
  it('arma un @graph con página, sitio, organización y migas', () => {
    const doc = build('CollectionPage');
    expect(doc['@context']).toBe('https://schema.org');
    const types = doc['@graph'].map((n) => n['@type']);
    expect(types).toEqual(['CollectionPage', 'WebSite', 'Organization', 'BreadcrumbList']);
    const page = node(doc['@graph'], 'CollectionPage')!;
    expect(page['url']).toBe(`${SITE}/es/zones/sayulita`);
    expect(page['inLanguage']).toBe('es-MX');
    expect(page['primaryImageOfPage']).toEqual({
      '@type': 'ImageObject',
      url: 'https://cdn.test/cms/og.jpg',
    });
  });

  it('las migas son una BreadcrumbList con posiciones (mínimo 2)', () => {
    const list = node(build('WebPage')['@graph'], 'BreadcrumbList')!;
    expect(list['itemListElement']).toEqual([
      { '@type': 'ListItem', position: 1, name: 'Inicio', item: `${SITE}/es` },
      { '@type': 'ListItem', position: 2, name: 'Sayulita', item: `${SITE}/es/zones/sayulita` },
    ]);
    expect(
      node(build('WebPage', {}, [breadcrumbs[0]!])['@graph'], 'BreadcrumbList'),
    ).toBeUndefined();
  });

  it('la organización sale de los ajustes SEO', () => {
    const org = node(build('WebPage')['@graph'], 'Organization')!;
    expect(org).toMatchObject({
      '@id': `${SITE}/#organization`,
      legalName: 'Chef Connect MX S.A. de C.V.',
      sameAs: ['https://instagram.com/chefconnectmx'],
      logo: { '@type': 'ImageObject', url: 'https://cdn.test/cms/logo.png' },
      contactPoint: { '@type': 'ContactPoint', email: 'hola@chefconnectmx.com' },
    });
  });

  it('sin ajustes usa el nombre del sitio y el logotipo de la marca', () => {
    const doc = buildSeoJsonLd({
      seo: seo('WebPage'),
      breadcrumbs: [],
      settings: null,
      siteUrl: SITE,
      mediaUrlFor: () => null,
    }) as { '@graph': Record<string, unknown>[] };
    expect(node(doc['@graph'], 'Organization')).toMatchObject({
      name: 'ChefConnectMX',
      url: SITE,
      logo: { url: `${SITE}/brand/pin.png` },
    });
  });

  it.each([
    ['AboutPage', 'AboutPage'],
    ['ContactPage', 'ContactPage'],
    ['FAQPage', 'WebPage'],
    ['Desconocido', 'WebPage'],
    ['Person', 'ProfilePage'],
    ['Organization', 'AboutPage'],
    ['ItemList', 'CollectionPage'],
  ])('tipo %s → nodo principal %s', (type, expected) => {
    expect(build(type)['@graph'][0]!['@type']).toBe(expected);
  });

  it('Person: ProfilePage con la persona como entidad principal', () => {
    const page = build('Person')['@graph'][0]!;
    expect(page['mainEntity']).toMatchObject({ '@type': 'Person', name: 'Sayulita' });
  });

  it('Service y Article agregan su nodo con el proveedor/editor', () => {
    const service = node(build('Service')['@graph'], 'Service')!;
    expect(service['provider']).toEqual({ '@id': `${SITE}/#organization` });
    const article = node(build('Article')['@graph'], 'Article')!;
    expect(article['publisher']).toEqual({ '@id': `${SITE}/#organization` });
    expect(String(article['headline']).length).toBeLessThanOrEqual(110);
  });

  it('mezcla los ajustes manuales en el nodo principal sin romper el documento', () => {
    const doc = build('Service', {
      areaServed: 'Sayulita',
      '@context': 'http://evil',
      '@graph': [],
    });
    const service = node(doc['@graph'], 'Service')!;
    expect(service['areaServed']).toBe('Sayulita');
    expect(service).not.toHaveProperty('@context');
    expect(doc['@context']).toBe('https://schema.org');
  });

  it('Organization: los ajustes manuales completan la organización', () => {
    const org = node(build('Organization', { foundingDate: '2026' })['@graph'], 'Organization')!;
    expect(org['foundingDate']).toBe('2026');
  });

  it('en inglés el idioma es en-US', () => {
    const english = {
      ...seo('WebPage'),
      openGraph: { ...seo('WebPage').openGraph, locale: 'en_US' as const },
    };
    const doc = buildSeoJsonLd({
      seo: english,
      breadcrumbs: [],
      settings,
      siteUrl: SITE,
      mediaUrlFor: () => null,
    }) as { '@graph': Record<string, unknown>[] };
    expect(doc['@graph'][0]!['inLanguage']).toBe('en-US');
  });
});

describe('itemListJsonLd', () => {
  it('lista con posiciones y nada si está vacía', () => {
    expect(itemListJsonLd('Aliados', [{ name: 'Ana', url: `${SITE}/es/chef/ana` }])).toMatchObject({
      '@type': 'ItemList',
      numberOfItems: 1,
      itemListElement: [{ position: 1, name: 'Ana' }],
    });
    expect(itemListJsonLd('Aliados', [])).toBeNull();
  });
});
