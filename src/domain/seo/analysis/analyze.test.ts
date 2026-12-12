import { describe, expect, it } from 'vitest';
import type { SeoDocument, SeoTextBlock } from '../document';
import { analyzeDocument, analyzeMetadata, toSnapshot } from './analyze';
import type { AnalysisContext, CheckId, CheckResult } from './types';
import { READABILITY_CHECK_IDS, SEO_CHECK_IDS } from './types';

// ---- Utilidades --------------------------------------------------------------------------------------------------

const p = (text: string): SeoTextBlock => ({ kind: 'paragraph', text });
const h = (level: 1 | 2 | 3, text: string): SeoTextBlock => ({ kind: 'heading', level, text });

/** Párrafo de relleno de `n` palabras sin la frase clave (oraciones de 10 palabras). */
const filler = (n: number, locale: 'es' | 'en' = 'es'): string => {
  const sentence =
    locale === 'es'
      ? 'Nuestro equipo prepara cada detalle con calma para tu mesa.'
      : 'Our team prepares every detail with care for your table.';
  const count = Math.ceil(n / 10);
  return Array.from({ length: count }, () => sentence).join(' ');
};

const spanish = (overrides: Partial<SeoDocument> = {}): SeoDocument => ({
  locale: 'es',
  path: '/es/chef-privado-sayulita',
  seoTitle: 'Chef privado en Sayulita · ChefConnectMX',
  metaDescription:
    'Reserva un chef privado en Sayulita con menú a tu gusto, ingredientes locales y pago en línea protegido por nuestra garantía.',
  focusKeyphrase: 'chef privado en Sayulita',
  relatedKeyphrases: [],
  cornerstone: false,
  blocks: [
    h(1, 'Chef privado en Sayulita'),
    p('Un chef privado en Sayulita cocina en tu villa. Tú eliges el menú y nosotros el resto.'),
    h(2, 'Cómo reservar a tu chef privado'),
    p(filler(320)),
  ],
  images: [{ alt: 'Chef privado sirviendo la cena en Sayulita', src: '/a.jpg' }],
  links: [
    { href: '/allies', text: 'Aliados', internal: true, nofollow: false },
    { href: 'https://www.visitmexico.com', text: 'México', internal: false, nofollow: false },
  ],
  ...overrides,
});

const english = (overrides: Partial<SeoDocument> = {}): SeoDocument => ({
  locale: 'en',
  path: '/en/private-chef-sayulita',
  seoTitle: 'Private chef in Sayulita · ChefConnectMX',
  metaDescription:
    'Book a private chef in Sayulita with a menu made for you, local ingredients and secure online payment backed by our guarantee.',
  focusKeyphrase: 'private chef in Sayulita',
  relatedKeyphrases: [],
  cornerstone: false,
  blocks: [
    h(1, 'Private chef in Sayulita'),
    p(
      'A private chef in Sayulita cooks at your villa. You choose the menu and we handle the rest.',
    ),
    h(2, 'How to book your private chef'),
    p(filler(320, 'en')),
  ],
  images: [{ alt: 'Private chef serving dinner in Sayulita', src: '/a.jpg' }],
  links: [
    { href: '/allies', text: 'Allies', internal: true, nofollow: false },
    { href: 'https://www.visitmexico.com', text: 'Mexico', internal: false, nofollow: false },
  ],
  ...overrides,
});

function check(doc: SeoDocument, id: CheckId, context: AnalysisContext = {}): CheckResult | null {
  const report = analyzeDocument(doc, context);
  return [...report.seo.results, ...report.readability.results].find((r) => r.id === id) ?? null;
}

const verdict = (doc: SeoDocument, id: CheckId, context?: AnalysisContext) => {
  const found = check(doc, id, context);
  return found ? `${found.rating}:${found.variant}` : null;
};

// ---- Generales ---------------------------------------------------------------------------------------------------

describe('análisis completo', () => {
  it('hay 22 comprobaciones SEO y 8 de legibilidad', () => {
    expect(SEO_CHECK_IDS).toHaveLength(22);
    expect(READABILITY_CHECK_IDS).toHaveLength(8);
    expect(new Set([...SEO_CHECK_IDS, ...READABILITY_CHECK_IDS]).size).toBe(30);
  });

  it('una página bien hecha sale en verde (es y en)', () => {
    for (const doc of [spanish(), english()]) {
      const report = analyzeDocument(doc, {
        keyphraseUsedBy: 0,
        duplicateTitleCount: 0,
        robotsIndex: true,
      });
      expect(report.seo.rating).toBe('good');
      expect(report.seo.score).toBeGreaterThanOrEqual(85);
      // 21: «frases relacionadas» no aplica sin relacionadas.
      expect(report.seo.results.length).toBe(21);
    }
  });

  it('cada resultado trae id, variante, parámetros y puntaje 0–9 (nunca texto)', () => {
    const report = analyzeDocument(spanish());
    for (const result of [...report.seo.results, ...report.readability.results]) {
      expect(result.score).toBeGreaterThanOrEqual(0);
      expect(result.score).toBeLessThanOrEqual(9);
      expect(result.variant).toMatch(/^[a-zA-Z]+$/);
      expect(typeof result.params).toBe('object');
    }
  });

  it('un documento vacío no lanza y queda en rojo', () => {
    const empty = spanish({
      seoTitle: '',
      metaDescription: '',
      focusKeyphrase: null,
      blocks: [],
      images: [],
      links: [],
      path: '/es',
    });
    const report = analyzeDocument(empty);
    expect(report.seo.rating).toBe('problem');
    expect(report.readability.results.map((r) => r.id)).toEqual(['readingEase']);
  });

  it('sin frase clave solo se reporta que falta (las comprobaciones que dependen de ella no aplican)', () => {
    const report = analyzeDocument(spanish({ focusKeyphrase: '' }));
    const ids = report.seo.results.map((r) => r.id);
    expect(ids).toContain('keyphraseLength');
    expect(ids).not.toContain('keyphraseInTitle');
    expect(ids).not.toContain('keyphraseDensity');
  });

  it('la instantánea es compacta y serializable', () => {
    const report = analyzeDocument(spanish());
    const snapshot = toSnapshot(report.seo, report.readability, new Date('2027-01-01T00:00:00Z'));
    expect(snapshot.version).toBe(1);
    expect(snapshot.analyzedAt).toBe('2027-01-01T00:00:00.000Z');
    expect(JSON.parse(JSON.stringify(snapshot))).toEqual(snapshot);
    expect(snapshot.seo.results[0]).not.toHaveProperty('score');
  });
});

// ---- Comprobaciones SEO ------------------------------------------------------------------------------------------

describe('1 · longitud de la frase clave', () => {
  it.each([
    ['chef privado', 'good:good'],
    ['chef privado para cena de aniversario en la playa', 'improvable:long'],
    [
      'chef privado vegano para cena romántica aniversario boda playa villa lujo',
      'problem:tooLong',
    ],
    ['', 'problem:missing'],
  ])('%s → %s', (keyphrase, expected) => {
    expect(verdict(spanish({ focusKeyphrase: keyphrase }), 'keyphraseLength')).toBe(expected);
  });
});

describe('2 · frase clave en el título', () => {
  it.each([
    ['Chef privado en Sayulita · ChefConnectMX', 'good:atStart'],
    ['El chef privado en Sayulita', 'good:atStart'],
    ['Reserva tu chef privado en Sayulita', 'improvable:notAtStart'],
    ['Sayulita: privado, tu chef', 'improvable:partial'],
    ['Cenas en la playa', 'problem:missing'],
    ['', 'problem:noTitle'],
  ])('es «%s» → %s', (title, expected) => {
    expect(verdict(spanish({ seoTitle: title }), 'keyphraseInTitle')).toBe(expected);
  });

  it('en inglés', () => {
    expect(verdict(english(), 'keyphraseInTitle')).toBe('good:atStart');
    expect(
      verdict(english({ seoTitle: 'Book a private chef in Sayulita' }), 'keyphraseInTitle'),
    ).toBe('improvable:notAtStart');
  });

  it('tolera tildes y plurales', () => {
    expect(
      verdict(
        spanish({ focusKeyphrase: 'cena romantica', seoTitle: 'Cenas Románticas' }),
        'keyphraseInTitle',
      ),
    ).toBe('good:atStart');
  });
});

describe('3 · frase clave en la meta descripción', () => {
  it.each([
    ['Reserva un chef privado en Sayulita hoy.', 'good:good'],
    [
      'Chef privado en Sayulita. Otro chef privado en Sayulita. Un tercer chef privado en Sayulita.',
      'improvable:tooMany',
    ],
    ['Reserva un cocinero a domicilio.', 'problem:missing'],
    ['', 'problem:noDescription'],
  ])('«%s» → %s', (description, expected) => {
    expect(verdict(spanish({ metaDescription: description }), 'keyphraseInMetaDescription')).toBe(
      expected,
    );
  });

  it('en inglés', () => {
    expect(verdict(english(), 'keyphraseInMetaDescription')).toBe('good:good');
  });
});

describe('4 · frase clave en la ruta', () => {
  it.each([
    ['/es/chef-privado-sayulita', 'good:good'],
    ['/es/chef-sayulita-cenas', 'good:good'],
    ['/es/chef-a-domicilio', 'improvable:partial'],
    ['/es/nosotros', 'problem:missing'],
  ])('%s → %s', (path, expected) => {
    expect(verdict(spanish({ path }), 'keyphraseInSlug')).toBe(expected);
  });

  it('frases de 1–2 palabras necesitan todas', () => {
    expect(
      verdict(spanish({ path: '/es/chef', focusKeyphrase: 'chef privado' }), 'keyphraseInSlug'),
    ).toBe('improvable:partial');
  });

  it('no aplica en la portada', () => {
    expect(check(spanish({ path: '/es' }), 'keyphraseInSlug')).toBeNull();
  });

  it('en inglés', () => {
    expect(verdict(english(), 'keyphraseInSlug')).toBe('good:good');
  });
});

describe('5 · frase clave en la introducción', () => {
  it('en una misma oración del primer párrafo', () => {
    expect(verdict(spanish(), 'keyphraseInIntroduction')).toBe('good:good');
    expect(verdict(english(), 'keyphraseInIntroduction')).toBe('good:good');
  });

  it('repartida en varias oraciones', () => {
    const doc = spanish({
      blocks: [h(1, 'Hola'), p('Somos un chef privado. Trabajamos en Sayulita.'), p(filler(300))],
    });
    expect(verdict(doc, 'keyphraseInIntroduction')).toBe('improvable:notInOneSentence');
  });

  it('ausente', () => {
    const doc = spanish({ blocks: [h(1, 'Hola'), p('Bienvenidos a la costa.'), p(filler(300))] });
    expect(verdict(doc, 'keyphraseInIntroduction')).toBe('problem:missing');
  });
});

describe('6 · frase clave en el H1', () => {
  it.each([
    ['Chef privado en Sayulita', 'good:good'],
    ['Tu chef en la costa', 'improvable:partial'],
    ['Bienvenidos', 'problem:missing'],
  ])('«%s» → %s', (heading, expected) => {
    const doc = spanish({ blocks: [h(1, heading), p(filler(300))] });
    expect(verdict(doc, 'keyphraseInH1')).toBe(expected);
  });

  it('sin H1 no aplica (lo cubre «un solo H1»)', () => {
    expect(check(spanish({ blocks: [p(filler(300))] }), 'keyphraseInH1')).toBeNull();
  });
});

describe('7 · frase clave en subtítulos', () => {
  const withSubheadings = (...titles: string[]) =>
    spanish({
      blocks: [
        h(1, 'Chef privado en Sayulita'),
        ...titles.flatMap((title) => [h(2, title), p(filler(80))]),
      ],
    });

  it('uno o dos subtítulos con el tema: bien', () => {
    expect(verdict(withSubheadings('Chef privado en Sayulita'), 'keyphraseInSubheadings')).toBe(
      'good:good',
    );
  });

  it('entre 30 y 75 %: bien', () => {
    expect(
      verdict(
        withSubheadings('Chef privado en Sayulita', 'Menú', 'Precios', 'Chef privado Sayulita'),
        'keyphraseInSubheadings',
      ),
    ).toBe('good:good');
  });

  it('menos del 30 %: mejorable; ninguno: problema; más del 75 %: mejorable', () => {
    expect(
      verdict(
        withSubheadings('Chef privado Sayulita', 'Menú', 'Precios', 'Vinos', 'Pagos'),
        'keyphraseInSubheadings',
      ),
    ).toBe('improvable:tooFew');
    expect(verdict(withSubheadings('Menú', 'Precios', 'Vinos'), 'keyphraseInSubheadings')).toBe(
      'problem:none',
    );
    expect(
      verdict(
        withSubheadings(
          'Chef privado Sayulita',
          'Chef privado en Sayulita',
          'Sayulita chef privado',
        ),
        'keyphraseInSubheadings',
      ),
    ).toBe('improvable:tooMany');
  });

  it('sin subtítulos no aplica', () => {
    expect(
      check(spanish({ blocks: [h(1, 'x'), p(filler(100))] }), 'keyphraseInSubheadings'),
    ).toBeNull();
  });
});

describe('8 · densidad de la frase clave', () => {
  const withMentions = (mentions: number, words = 400) =>
    spanish({
      blocks: [
        p(Array.from({ length: mentions }, () => 'Un chef privado en Sayulita cocina.').join(' ')),
        p(filler(words - mentions * 6)),
      ],
    });

  it.each([
    [0, 'problem:none'],
    [1, 'improvable:tooLow'],
    [4, 'good:good'],
    [14, 'improvable:tooHigh'],
    [20, 'problem:wayTooHigh'],
  ])('%i menciones en ~400 palabras → %s', (mentions, expected) => {
    expect(verdict(withMentions(mentions), 'keyphraseDensity')).toBe(expected);
  });

  it('en textos de 50–99 palabras cuenta apariciones (1–2 bien)', () => {
    const short = spanish({ blocks: [p('Un chef privado en Sayulita cocina.'), p(filler(60))] });
    expect(verdict(short, 'keyphraseDensity')).toBe('good:good');
  });

  it('con menos de 50 palabras no aplica', () => {
    expect(
      check(spanish({ blocks: [p('Chef privado en Sayulita.')] }), 'keyphraseDensity'),
    ).toBeNull();
  });

  it('informa el porcentaje', () => {
    const result = check(withMentions(4), 'keyphraseDensity')!;
    expect(result.params['count']).toBe(4);
    expect(Number(result.params['density'])).toBeGreaterThan(0.5);
  });
});

describe('9 · frase clave en el alt de las imágenes', () => {
  it.each([
    [[{ alt: 'Chef privado en Sayulita sirviendo', src: '' }], 'good:good'],
    [[{ alt: 'Una mesa en la playa', src: '' }], 'problem:missing'],
    [
      [{ alt: 'chef privado sayulita chef privado sayulita chef privado sayulita', src: '' }],
      'problem:stuffed',
    ],
  ])('%j → %s', (images, expected) => {
    expect(verdict(spanish({ images }), 'keyphraseInImageAlt')).toBe(expected);
  });

  it('sin imágenes no aplica', () => {
    expect(check(spanish({ images: [] }), 'keyphraseInImageAlt')).toBeNull();
  });
});

describe('10 · frase clave ya usada', () => {
  it.each([
    [0, 'good:good'],
    [1, 'improvable:once'],
    [3, 'problem:many'],
  ])('usada por %i → %s', (usedBy, expected) => {
    expect(verdict(spanish(), 'keyphraseUsedBefore', { keyphraseUsedBy: usedBy })).toBe(expected);
  });

  it('sin el dato de la API no aplica', () => {
    expect(check(spanish(), 'keyphraseUsedBefore')).toBeNull();
    expect(check(spanish(), 'keyphraseUsedBefore', { keyphraseUsedBy: null })).toBeNull();
  });
});

describe('11 · frases clave relacionadas', () => {
  it.each([
    [['cocina local'], 'problem:none'],
    [['villa', 'menú'], 'good:good'],
    [['villa', 'tequila'], 'improvable:some'],
  ])('%j → %s', (related, expected) => {
    expect(verdict(spanish({ relatedKeyphrases: related }), 'relatedKeyphrases')).toBe(expected);
  });

  it('sin relacionadas no aplica', () => {
    expect(check(spanish(), 'relatedKeyphrases')).toBeNull();
  });
});

describe('12 · longitud del texto', () => {
  it.each([
    [320, false, 'good:good'],
    [260, false, 'improvable:short'],
    [100, false, 'problem:tooShort'],
    [950, true, 'good:goodCornerstone'],
    [400, true, 'improvable:shortCornerstone'],
    [150, true, 'problem:tooShortCornerstone'],
  ])('%i palabras (piedra angular: %s) → %s', (words, cornerstone, expected) => {
    const doc = spanish({ cornerstone, blocks: [p(filler(words))] });
    expect(verdict(doc, 'textLength')).toBe(expected);
  });
});

describe('13 · un solo H1', () => {
  it.each([
    [[h(1, 'Uno')], 'good:good'],
    [[h(2, 'Dos')], 'problem:none'],
    [[h(1, 'Uno'), h(1, 'Otro')], 'problem:many'],
  ])('%j → %s', (blocks, expected) => {
    expect(verdict(spanish({ blocks: [...blocks, p(filler(50))] }), 'singleH1')).toBe(expected);
  });
});

describe('14 · imágenes', () => {
  it('con y sin imágenes', () => {
    expect(verdict(spanish(), 'imagesPresent')).toBe('good:good');
    expect(verdict(spanish({ images: [] }), 'imagesPresent')).toBe('problem:none');
  });
});

describe('15 · texto alternativo de las imágenes', () => {
  it.each([
    ['Chef emplatando un postre', 'good:good'],
    ['', 'improvable:missing'],
    ['IMG_1234', 'problem:fileName'],
    ['foto-cena.jpg', 'problem:fileName'],
    ['Imagen de una cena', 'improvable:generic'],
    ['Photo of a dinner', 'improvable:generic'],
    ['x'.repeat(220), 'improvable:tooLong'],
  ])('«%s» → %s', (alt, expected) => {
    expect(verdict(spanish({ images: [{ alt, src: '/a.jpg' }] }), 'imageAltAttributes')).toBe(
      expected,
    );
  });

  it('un número en el texto no es un nombre de archivo', () => {
    expect(
      verdict(
        spanish({ images: [{ alt: 'Cena para 100 personas', src: '' }] }),
        'imageAltAttributes',
      ),
    ).toBe('good:good');
  });
});

describe('16 · enlaces internos', () => {
  const link = (internal: boolean, nofollow = false) => ({
    href: '/x',
    text: 'x',
    internal,
    nofollow,
  });
  it.each([
    [[link(true)], false, 'good:good'],
    [[link(true, true)], false, 'improvable:nofollow'],
    [[link(false)], false, 'problem:none'],
    [[link(true)], true, 'improvable:fewCornerstone'],
    [[link(true), link(true), link(true)], true, 'good:good'],
  ])('%j (piedra angular %s) → %s', (links, cornerstone, expected) => {
    expect(verdict(spanish({ links, cornerstone }), 'internalLinks')).toBe(expected);
  });
});

describe('17 · enlaces salientes', () => {
  const link = (internal: boolean, nofollow = false) => ({
    href: '/x',
    text: 'x',
    internal,
    nofollow,
  });
  it.each([
    [[link(false)], 'good:good'],
    [[link(false, true)], 'improvable:nofollow'],
    [[link(true)], 'improvable:none'],
  ])('%j → %s', (links, expected) => {
    expect(verdict(spanish({ links }), 'outboundLinks')).toBe(expected);
  });
});

describe('18 · ancho del título en píxeles', () => {
  it.each([
    ['Chef privado en Sayulita · ChefConnectMX', 'good:good'],
    ['Chef', 'improvable:short'],
    [
      'Chef privado en Sayulita para cenas románticas, aniversarios y bodas pequeñas · ChefConnectMX',
      'problem:tooWide',
    ],
    ['', 'problem:empty'],
  ])('«%s» → %s', (seoTitle, expected) => {
    expect(verdict(spanish({ seoTitle }), 'titleWidth')).toBe(expected);
  });

  it('las mayúsculas anchas cuentan más que las minúsculas', () => {
    const narrow = check(
      spanish({ seoTitle: 'iiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiiii' }),
      'titleWidth',
    )!;
    const wide = check(
      spanish({ seoTitle: 'WWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWWW' }),
      'titleWidth',
    )!;
    expect(narrow.params['width']).toBeLessThan(Number(wide.params['width']));
    expect(wide.rating).toBe('problem');
  });
});

describe('19 · longitud de la meta descripción', () => {
  it.each([
    ['x'.repeat(140), 'good:good'],
    ['x'.repeat(80), 'improvable:short'],
    ['x'.repeat(170), 'improvable:long'],
    ['   ', 'problem:empty'],
  ])('%#: → %s', (metaDescription, expected) => {
    expect(verdict(spanish({ metaDescription }), 'metaDescriptionLength')).toBe(expected);
  });
});

describe('20 · calidad de la ruta', () => {
  it.each([
    ['/es/chef-privado-sayulita', 'good:good'],
    ['/es/chef-privado-en-la-playa', 'improvable:stopwords'],
    ['/es/chef-privado-cena-boda-aniversario-playa-villa', 'improvable:tooManyWords'],
    [`/es/${'a'.repeat(40)}/${'b'.repeat(40)}`, 'improvable:tooLong'],
  ])('%s → %s', (path, expected) => {
    expect(verdict(spanish({ path }), 'slugQuality')).toBe(expected);
  });

  it('una ruta de una sola palabra o con pronombres no se marca («/nosotros», «/about»)', () => {
    expect(verdict(spanish({ path: '/es/nosotros' }), 'slugQuality')).toBe('good:good');
    expect(verdict(spanish({ path: '/es/sobre-nosotros' }), 'slugQuality')).toBe('good:good');
    expect(verdict(english({ path: '/en/about' }), 'slugQuality')).toBe('good:good');
  });

  it('en inglés usa las palabras vacías del inglés', () => {
    expect(verdict(english({ path: '/en/chef-for-the-beach' }), 'slugQuality')).toBe(
      'improvable:stopwords',
    );
    expect(verdict(english({ path: '/en/chef-con-playa' }), 'slugQuality')).toBe('good:good');
  });
});

describe('21 · título único', () => {
  it('según la auditoría de la API', () => {
    expect(verdict(spanish(), 'titleUnique', { duplicateTitleCount: 0 })).toBe('good:good');
    expect(verdict(spanish(), 'titleUnique', { duplicateTitleCount: 2 })).toBe('problem:duplicate');
    expect(check(spanish(), 'titleUnique')).toBeNull();
  });
});

describe('22 · indexación y canonical', () => {
  const self = 'https://chefconnectmx.com/es/chef-privado-sayulita';
  it.each([
    [{ robotsIndex: true, selfUrl: self }, 'good:good'],
    [{ robotsIndex: true, selfUrl: self, canonicalUrl: `${self}/` }, 'good:good'],
    [
      { robotsIndex: true, selfUrl: self, canonicalUrl: 'https://chefconnectmx.com/es' },
      'improvable:canonicalElsewhere',
    ],
    [{ robotsIndex: false }, 'problem:noindex'],
  ])('%j → %s', (context, expected) => {
    expect(verdict(spanish(), 'indexability', context)).toBe(expected);
  });
});

describe('análisis de metadatos (entidades del catálogo)', () => {
  it('solo evalúa título, descripción, ruta, frase clave y robots', () => {
    const result = analyzeMetadata(spanish(), { keyphraseUsedBy: 0, robotsIndex: true });
    const ids = result.results.map((r) => r.id);
    expect(ids).toEqual([
      'keyphraseLength',
      'keyphraseInTitle',
      'keyphraseInMetaDescription',
      'keyphraseInSlug',
      'keyphraseUsedBefore',
      'titleWidth',
      'metaDescriptionLength',
      'indexability',
    ]);
    expect(result.rating).toBe('good');
  });
});

// ---- Legibilidad -------------------------------------------------------------------------------------------------

describe('legibilidad', () => {
  const easyEs =
    'Reserva tu cena. El chef llega a tu casa. Cocina con calma. Tú disfrutas con tu familia. Al final, limpia todo. Así de fácil.';
  const hardEs =
    'La implementación sistemática de metodologías gastronómicas contemporáneas, fundamentadas en investigaciones interdisciplinarias exhaustivas, posibilita experiencias organolépticas extraordinariamente sofisticadas e indudablemente memorables para comensales particularmente exigentes.';

  describe('1 · facilidad de lectura', () => {
    it('INFLESZ en español: texto sencillo bien, rebuscado mal', () => {
      const easy = check(spanish({ blocks: [p(Array(5).fill(easyEs).join(' '))] }), 'readingEase')!;
      expect(easy.rating).toBe('good');
      expect(easy.params['formula']).toBe('inflesz');
      const hard = check(spanish({ blocks: [p(Array(3).fill(hardEs).join(' '))] }), 'readingEase')!;
      expect(hard.rating).toBe('problem');
      expect(hard.params['level']).toBe('veryHard');
    });

    it('Flesch en inglés', () => {
      const easyEn =
        'Book your dinner. The chef comes to your home. You relax. We clean up. It is that easy.';
      const result = check(
        english({ blocks: [p(Array(6).fill(easyEn).join(' '))] }),
        'readingEase',
      )!;
      expect(result.params['formula']).toBe('flesch');
      expect(result.rating).toBe('good');
    });

    it('con menos de 50 palabras avisa que falta texto', () => {
      expect(verdict(spanish({ blocks: [p(easyEs)] }), 'readingEase')).toBe(
        'improvable:notEnoughText',
      );
    });
  });

  describe('2 · oraciones largas', () => {
    const long = Array(30).fill('palabra').join(' ') + '.';
    const short = 'Una oración breve y clara para leer.';
    it.each([
      [[short, short, short, short], 'good:good'],
      [[long, long, short, short], 'problem:wayTooMany'],
    ])('%#', (list, expected) => {
      const blocks = [p([...list, ...list, ...list].join(' '))];
      expect(verdict(spanish({ blocks }), 'sentenceLength')).toBe(expected);
    });

    it('el límite es 25 en español y 20 en inglés', () => {
      const twentyTwo = (word: string) =>
        `${[word.toUpperCase(), ...Array(21).fill(word)].join(' ')}.`;
      const doc = (locale: 'es' | 'en') =>
        (locale === 'es' ? spanish : english)({
          blocks: [
            p(
              Array(4)
                .fill(twentyTwo(locale === 'es' ? 'casa' : 'word'))
                .join(' '),
            ),
          ],
        });
      expect(check(doc('es'), 'sentenceLength')!.rating).toBe('good');
      expect(check(doc('en'), 'sentenceLength')!.rating).toBe('problem');
      expect(check(doc('en'), 'sentenceLength')!.params['limit']).toBe(20);
    });
  });

  describe('3 · párrafos largos', () => {
    it.each([
      [100, 'good:good'],
      [170, 'improvable:long'],
      [230, 'problem:tooLong'],
    ])('%i palabras → %s', (words, expected) => {
      expect(verdict(spanish({ blocks: [p(filler(words))] }), 'paragraphLength')).toBe(expected);
    });
  });

  describe('4 · distribución de subtítulos', () => {
    it.each([
      [[p(filler(200))], 'good:shortText'],
      [[p(filler(400))], 'problem:none'],
      [[p(filler(100)), h(2, 'A'), p(filler(200)), h(2, 'B'), p(filler(150))], 'good:good'],
      [[h(2, 'A'), p(filler(320))], 'improvable:long'],
      [[h(2, 'A'), p(filler(400))], 'problem:tooLong'],
    ])('%#: → %s', (blocks, expected) => {
      expect(verdict(spanish({ blocks }), 'subheadingDistribution')).toBe(expected);
    });
  });

  describe('5 · palabras de transición', () => {
    const plain = 'El chef cocina en tu casa.';
    const linked = 'Además, el chef cocina en tu casa.';
    const text = (withTransitions: number, total = 40) =>
      Array.from({ length: total }, (_, i) => (i < withTransitions ? linked : plain)).join(' ');
    it.each([
      [16, 'good:good'],
      [10, 'improvable:few'],
      [2, 'problem:tooFew'],
    ])('%i de 40 oraciones → %s', (count, expected) => {
      expect(verdict(spanish({ blocks: [p(text(count))] }), 'transitionWords')).toBe(expected);
    });

    it('reconoce expresiones de varias palabras (es/en)', () => {
      const es = Array(40).fill('Sin embargo, la cena es temprano.').join(' ');
      expect(verdict(spanish({ blocks: [p(es)] }), 'transitionWords')).toBe('good:good');
      const en = Array(40).fill('On the other hand, dinner is early.').join(' ');
      expect(verdict(english({ blocks: [p(en)] }), 'transitionWords')).toBe('good:good');
    });

    it('con 200 palabras o menos no aplica', () => {
      expect(check(spanish({ blocks: [p(text(0, 20))] }), 'transitionWords')).toBeNull();
    });
  });

  describe('6 · voz pasiva', () => {
    const active = 'El chef prepara la cena con calma.';
    it('español: «ser» + participio (regular e irregular), con adverbio en medio', () => {
      const passives = [
        'La cena fue preparada por el chef.',
        'Los platos serán servidos a las ocho.',
        'El menú fue cuidadosamente escrito.',
      ];
      const doc = spanish({ blocks: [p([...passives, ...Array(7).fill(active)].join(' '))] });
      expect(verdict(doc, 'passiveVoice')).toBe('problem:tooMuch');
      expect(check(doc, 'passiveVoice')!.params['count']).toBe(3);
    });

    it('español: «estar» + participio no es pasiva', () => {
      const doc = spanish({
        blocks: [p(Array(10).fill('La mesa está preparada para ti.').join(' '))],
      });
      expect(verdict(doc, 'passiveVoice')).toBe('good:good');
    });

    it('inglés: «be» + participio', () => {
      const doc = english({
        blocks: [
          p(
            [
              'Dinner was cooked by the chef.',
              'The menu is written for you.',
              ...Array(8).fill('The chef cooks dinner at home.'),
            ].join(' '),
          ),
        ],
      });
      expect(check(doc, 'passiveVoice')!.params['count']).toBe(2);
      expect(verdict(doc, 'passiveVoice')).toBe('problem:tooMuch');
    });

    it('inglés: «I am tired» no es pasiva', () => {
      const doc = english({
        blocks: [p(Array(10).fill('I am tired after the party tonight.').join(' '))],
      });
      expect(verdict(doc, 'passiveVoice')).toBe('good:good');
    });
  });

  describe('7 · oraciones consecutivas que empiezan igual', () => {
    it('tres seguidas con la misma palabra es un problema', () => {
      const doc = spanish({
        blocks: [p('El chef llega. El chef cocina. El chef limpia. Tú disfrutas.'), p(filler(60))],
      });
      const result = check(doc, 'consecutiveSentences')!;
      expect(result.rating).toBe('problem');
      expect(result.params['word']).toBe('el');
    });

    it('dos seguidas está bien', () => {
      const doc = spanish({ blocks: [p('El chef llega. El chef cocina. Tú disfrutas.')] });
      expect(verdict(doc, 'consecutiveSentences')).toBe('good:good');
    });
  });

  describe('8 · variedad en la longitud de las oraciones', () => {
    it('oraciones todas iguales son monótonas', () => {
      expect(verdict(spanish({ blocks: [p(filler(100))] }), 'sentenceVariety')).toBe(
        'problem:monotonous',
      );
    });

    it('mezcla de cortas y largas está bien', () => {
      const varied = [
        'Reserva hoy.',
        'El chef llega a tu casa con todo lo necesario para cocinar una cena de varios tiempos.',
        'Tú descansas.',
        'Al terminar, deja la cocina tan limpia como la encontró y se despide.',
        'Así de simple.',
        'Puedes pedir maridaje con vinos mexicanos seleccionados por un sommelier certificado de la región.',
      ].join(' ');
      expect(verdict(spanish({ blocks: [p(varied)] }), 'sentenceVariety')).toBe('good:good');
    });

    it('con menos de cinco oraciones no aplica', () => {
      expect(check(spanish({ blocks: [p('Uno. Dos. Tres.')] }), 'sentenceVariety')).toBeNull();
    });
  });
});
