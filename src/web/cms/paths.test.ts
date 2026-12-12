import { describe, expect, it } from 'vitest';
import {
  checkPagePath,
  isEmbedAllowed,
  isInternalHref,
  isSafeHref,
  localeOfPath,
  localizeHref,
  normalizePagePath,
  pathFromSegments,
  publicPath,
  sectionHref,
  translationPath,
} from './paths';

describe('traducción de una ruta de otro idioma', () => {
  const alternates = [
    { locale: 'es', path: '/quienes-somos' },
    { locale: 'en', path: '/nosotros' },
  ] as const;

  it('lleva a la ruta de la traducción en el idioma pedido', () => {
    expect(translationPath('en', '/quienes-somos', alternates)).toBe('/en/nosotros');
  });

  it('no redirige si no hay traducción a ese idioma o si usa la misma ruta', () => {
    expect(translationPath('en', '/quienes-somos', [alternates[0]])).toBeNull();
    expect(translationPath('en', '/guias', [{ locale: 'en', path: '/guias' }])).toBeNull();
  });

  it('la portada traducida queda en la raíz del idioma', () => {
    expect(translationPath('en', '/inicio', [{ locale: 'en', path: '/' }])).toBe('/en');
  });
});

describe('rutas de página', () => {
  it('normaliza como la API: minúsculas, una barra, sin barra final, sin query ni fragmento', () => {
    expect(normalizePagePath('Nosotros/')).toBe('/nosotros');
    expect(normalizePagePath('//guias///sayulita/')).toBe('/guias/sayulita');
    expect(normalizePagePath('  /  ')).toBe('/');
    expect(normalizePagePath('/Nosotros/?a=1#x')).toBe('/nosotros');
    expect(normalizePagePath('\\guias\\vallarta')).toBe('/guias/vallarta');
  });

  it('acepta rutas válidas y la portada', () => {
    expect(checkPagePath('/nosotros')).toEqual({ ok: true, path: '/nosotros' });
    expect(checkPagePath('/guias/sayulita/cenas/navidad')).toEqual({
      ok: true,
      path: '/guias/sayulita/cenas/navidad',
    });
    expect(checkPagePath('/')).toEqual({ ok: true, path: '/' });
    // Los segmentos reservados solo cuentan en primer lugar.
    expect(checkPagePath('/guias/chef').ok).toBe(true);
  });

  it('rechaza rutas mal formadas', () => {
    for (const raw of [
      '',
      '/nosotros?x=1',
      '/sobre-nosotrós',
      '/sobre nosotros',
      '/-a',
      '/a--b',
      '/a/b/c/d/e',
      '/robots.txt',
    ]) {
      expect(checkPagePath(raw), raw).toMatchObject({ ok: false, reason: 'invalid_path' });
    }
  });

  it('rechaza el primer segmento reservado, salvo las páginas en código editables en su ruta exacta', () => {
    expect(checkPagePath('/allies/nuevo')).toEqual({
      ok: false,
      reason: 'reserved_path',
      segment: 'allies',
    });
    expect(checkPagePath('/chef')).toMatchObject({ ok: false, reason: 'reserved_path' });
    expect(checkPagePath('/how-it-works')).toEqual({ ok: true, path: '/how-it-works' });
    expect(checkPagePath('/FAQ/')).toEqual({ ok: true, path: '/faq' });
    expect(checkPagePath('/legal/terms')).toEqual({ ok: true, path: '/legal/terms' });
    expect(checkPagePath('/faq/otra')).toMatchObject({ ok: false, reason: 'reserved_path' });
    expect(checkPagePath('/legal/cookies')).toMatchObject({ ok: false, reason: 'reserved_path' });
  });

  it('arma la ruta desde los segmentos de la URL y la ruta pública con idioma', () => {
    expect(pathFromSegments(['nosotros', 'Equipo'])).toBe('/nosotros/equipo');
    expect(pathFromSegments([])).toBe('/');
    expect(pathFromSegments(['%E0%A4%A'])).toBe('/%e0%a4%a');
    expect(publicPath('es', '/')).toBe('/es');
    expect(publicPath('en', '/about-us')).toBe('/en/about-us');
  });
});

describe('enlaces del contenido', () => {
  it('solo admite https, mailto, tel, rutas del sitio y anclas', () => {
    for (const href of [
      'https://wa.me/52',
      'mailto:a@b.mx',
      'tel:+52322',
      '/allies?type=chef',
      '#zonas',
      'nosotros',
      '',
    ]) {
      expect(isSafeHref(href), href).toBe(true);
    }
    for (const href of [
      'http://x.com',
      '//evil.com',
      'javascript:alert(1)',
      'JavaScript:x',
      'data:text/html,x',
      'vbscript:x',
      'ftp://x',
    ]) {
      expect(isSafeHref(href), href).toBe(false);
    }
  });

  it('las rutas del sitio quedan sin idioma para SmartLink (que agrega el visitado)', () => {
    const origin = 'https://chefconnectmx.com';
    expect(sectionHref('/how-it-works', 'es', origin)).toBe('/how-it-works');
    expect(sectionHref('nosotros', 'es', origin)).toBe('/nosotros');
    expect(sectionHref('/es/faq', 'es', origin)).toBe('/faq');
    expect(sectionHref('/es', 'es', origin)).toBe('/');
    // Un enlace explícito al otro idioma se respeta tal cual (URL absoluta: SmartLink no le agrega prefijo).
    expect(sectionHref('/en/faq', 'es', origin)).toBe('https://chefconnectmx.com/en/faq');
    expect(sectionHref('https://wa.me/52', 'es', origin)).toBe('https://wa.me/52');
    expect(sectionHref('#zonas', 'es', origin)).toBe('#zonas');
  });

  it('el HTML recibe el prefijo del idioma visitado salvo que ya tenga uno', () => {
    expect(localizeHref('/how-it-works', 'en')).toBe('/en/how-it-works');
    expect(localizeHref('/', 'es')).toBe('/es');
    expect(localizeHref('/?a=1', 'es')).toBe('/es?a=1');
    expect(localizeHref('/en/faq', 'es')).toBe('/en/faq');
    expect(localizeHref('mailto:a@b.mx', 'es')).toBe('mailto:a@b.mx');
    expect(localeOfPath('/english')).toBeNull();
    expect(localeOfPath('/en?x')).toBe('en');
  });

  it('distingue enlaces internos de externos', () => {
    expect(isInternalHref('/allies')).toBe(true);
    expect(isInternalHref('https://chefconnectmx.com/es', ['chefconnectmx.com'])).toBe(true);
    expect(isInternalHref('https://google.com')).toBe(false);
    expect(isInternalHref('//evil.com')).toBe(false);
  });

  it('«Incrustar» solo acepta YouTube sin cookies y Google Maps por https', () => {
    expect(isEmbedAllowed('https://www.youtube-nocookie.com/embed/abc')).toBe(true);
    expect(isEmbedAllowed('https://www.google.com/maps/embed?pb=1')).toBe(true);
    expect(isEmbedAllowed('https://www.youtube.com/embed/abc')).toBe(false);
    expect(isEmbedAllowed('http://www.youtube-nocookie.com/embed/abc')).toBe(false);
    expect(isEmbedAllowed('https://evil.com/?www.google.com')).toBe(false);
    expect(isEmbedAllowed('no es url')).toBe(false);
  });
});
