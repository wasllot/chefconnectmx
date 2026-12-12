import { describe, expect, it } from 'vitest';
import type { CmsMediaRef, CmsPuckData } from '@/application/read-models/cms';
import { toSeoDocument, type SeoDocumentMeta } from './seo-document';

const media: CmsMediaRef = {
  id: 'm1',
  path: 'cms/2027/01/m1.jpg',
  mime: 'image/jpeg',
  width: 1800,
  height: 1200,
  alt: 'Alt de la biblioteca',
  caption: null,
  focalX: 50,
  focalY: 50,
  dominantColor: null,
  variants: [],
};

const meta: SeoDocumentMeta = {
  locale: 'es',
  path: '/es/nosotros',
  seoTitle: 'Nosotros · ChefConnectMX',
  metaDescription: 'Quiénes somos',
  focusKeyphrase: 'chef privado',
  relatedKeyphrases: [],
  cornerstone: false,
  siteHosts: ['chefconnectmx.com'],
  media: { m1: media },
  mediaBaseUrl: 'https://api.test/storage/ally-media',
};

const data: CmsPuckData = {
  root: { props: { title: 'Nosotros' } },
  zones: {},
  content: [
    {
      type: 'EditorialHero',
      props: {
        id: 'h',
        label: 'Quiénes somos',
        title: 'Cocina privada',
        intro: 'Un equipo local.',
        image: { mediaId: 'm1', alt: '' },
        primaryCta: { label: 'Ver chefs', href: '/allies' },
      },
    },
    {
      type: 'TextImage',
      props: {
        id: 't',
        title: 'Nuestra historia',
        body: '<p>Empezamos en <a href="https://ejemplo.com" rel="nofollow">Sayulita</a>.</p><h2>Hoy</h2><ul><li>Uno</li></ul>',
        bullets: [{ text: 'Chefs verificados' }],
        image: { mediaId: null, photo: 'plating', alt: 'Plato con higos' },
      },
    },
    {
      type: 'Faq',
      props: {
        id: 'f',
        title: 'Preguntas',
        items: [{ question: '¿Cómo pago?', answer: '<p>Por adelantado.</p>' }],
      },
    },
    { type: 'Divider', props: { id: 'd' } },
    { type: 'Desconocido', props: { id: 'x', title: 'No cuenta' } },
  ],
};

describe('contenido de Puck → SeoDocument', () => {
  const doc = toSeoDocument(data, meta);

  it('lleva los metadatos tal cual', () => {
    expect(doc).toMatchObject({
      locale: 'es',
      path: '/es/nosotros',
      seoTitle: 'Nosotros · ChefConnectMX',
      metaDescription: 'Quiénes somos',
      focusKeyphrase: 'chef privado',
    });
  });

  it('pone el texto en orden de lectura con los títulos como encabezados (H1 héroe, H2 sección, H3 elemento)', () => {
    expect(doc.blocks).toEqual([
      { kind: 'paragraph', text: 'Quiénes somos' },
      { kind: 'heading', level: 1, text: 'Cocina privada' },
      { kind: 'paragraph', text: 'Un equipo local.' },
      { kind: 'heading', level: 2, text: 'Nuestra historia' },
      { kind: 'paragraph', text: 'Empezamos en Sayulita.' },
      { kind: 'heading', level: 3, text: 'Hoy' },
      { kind: 'listItem', text: 'Uno' },
      { kind: 'listItem', text: 'Chefs verificados' },
      { kind: 'heading', level: 2, text: 'Preguntas' },
      { kind: 'heading', level: 3, text: '¿Cómo pago?' },
      { kind: 'paragraph', text: 'Por adelantado.' },
    ]);
  });

  it('imágenes con su alt (el del bloque o el de la biblioteca) y su URL', () => {
    expect(doc.images[0]).toEqual({
      alt: 'Alt de la biblioteca',
      src: 'https://api.test/storage/ally-media/cms/2027/01/m1.jpg',
    });
    expect(doc.images[1]?.alt).toBe('Plato con higos');
  });

  it('enlaces con su texto, si son internos y si llevan nofollow', () => {
    expect(doc.links).toEqual([
      { href: '/allies', text: 'Ver chefs', internal: true, nofollow: false },
      { href: 'https://ejemplo.com', text: 'Sayulita', internal: false, nofollow: true },
    ]);
  });
});
