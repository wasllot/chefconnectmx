import { describe, expect, it } from 'vitest';
import {
  RedirectMatcher,
  applyRule,
  isRedirectSnapshot,
  normalizePath,
  withQuery,
  type SnapshotRule,
} from './redirects';

const rule = (m: SnapshotRule['m'], s: string, t: string, c = 301, q = true): SnapshotRule => ({
  m,
  s,
  t,
  c,
  q,
});

describe('normalización de rutas (igual que la API)', () => {
  it.each([
    ['/es/Nosotros/', '/es/nosotros'],
    ['es/nosotros', '/es/nosotros'],
    ['//es///nosotros//', '/es/nosotros'],
    ['/es/nosotros?x=1#y', '/es/nosotros'],
    ['\\our-chefs\\', '/our-chefs'],
    ['/', '/'],
    ['', '/'],
    ['  /BLOG  ', '/blog'],
  ])('%s → %s', (raw, expected) => {
    expect(normalizePath(raw)).toBe(expected);
  });
});

describe('aplicar una regla', () => {
  it('exacta', () => {
    expect(applyRule(rule('exact', '/es/nosotros', '/es/how-it-works'), '/es/nosotros')).toBe(
      '/es/how-it-works',
    );
    expect(applyRule(rule('exact', '/es/nosotros', '/x'), '/es/nosotros/equipo')).toBeNull();
  });

  it('prefijo: cubre /blog y /blog/x pero no /blogger, y agrega el resto al destino', () => {
    const blog = rule('prefix', '/blog', '/es/');
    expect(applyRule(blog, '/blog')).toBe('/es');
    expect(applyRule(blog, '/blog/receta/tacos')).toBe('/es/receta/tacos');
    expect(applyRule(blog, '/blogger')).toBeNull();
  });

  it('prefijo con query en el destino la conserva al final', () => {
    expect(applyRule(rule('prefix', '/old', '/es/allies?type=chef'), '/old/x')).toBe(
      '/es/allies/x?type=chef',
    );
  });

  it('expresión regular con $1…$9 (y grupos vacíos)', () => {
    const regex = rule('regex', '^/our-(chefs|mixologists)/([a-z-]+)$', '/es/$1/$2');
    expect(applyRule(regex, '/our-chefs/mariana-ortega')).toBe('/es/chefs/mariana-ortega');
    expect(applyRule(regex, '/our-sommeliers/x')).toBeNull();
    expect(applyRule(rule('regex', '^/a(b)?$', '/x$1y'), '/a')).toBe('/xy');
    expect(applyRule(rule('regex', '^/p/(\\d+)$', '/es/p-$1-$0'), '/p/42')).toBe('/es/p-42-/p/42');
  });

  it('410 y 451 devuelven destino vacío', () => {
    expect(applyRule(rule('exact', '/viejo', '', 410), '/viejo')).toBe('');
    expect(applyRule(rule('prefix', '/legal-mx', '', 451), '/legal-mx/x')).toBe('');
    expect(applyRule(rule('regex', '^/tmp-', '', 410), '/tmp-1')).toBe('');
  });

  it('una expresión inválida nunca coincide', () => {
    expect(applyRule(rule('regex', '([', '/x'), '/a')).toBeNull();
  });
});

describe('RedirectMatcher', () => {
  const matcher = new RedirectMatcher([
    rule('exact', '/es/nosotros-viejo', '/es/how-it-works'),
    rule('exact', '/blog/especial', '/es/especial', 302),
    rule('prefix', '/blog', '/es'),
    rule('prefix', '/blog/recetas', '/es/recetas'),
    rule('regex', '^/blog/(.+)$', '/es/nunca-$1'),
    rule('regex', '^/wp-(.*)', '', 410),
    rule('regex', '([', '/invalida'),
    rule('exact', '/sin-query', '/destino', 308, false),
  ]);

  it('descarta las expresiones inválidas', () => {
    expect(matcher.size).toBe(7);
  });

  it('normaliza la ruta de la petición antes de comparar', () => {
    expect(matcher.match('/ES/Nosotros-Viejo/')).toEqual({
      target: '/es/how-it-works',
      status: 301,
      preserveQuery: true,
    });
  });

  it('orden: exactas, luego el prefijo más largo, luego expresiones', () => {
    expect(matcher.match('/blog/especial')?.target).toBe('/es/especial');
    expect(matcher.match('/blog/recetas/mole')?.target).toBe('/es/recetas/mole');
    expect(matcher.match('/blog/otra')?.target).toBe('/es/otra');
  });

  it('410 sin destino', () => {
    expect(matcher.match('/wp-login.php')).toEqual({
      target: '',
      status: 410,
      preserveQuery: true,
    });
  });

  it('respeta «conservar query»', () => {
    expect(matcher.match('/sin-query')?.preserveQuery).toBe(false);
  });

  it('sin coincidencia → null', () => {
    expect(matcher.match('/es/allies')).toBeNull();
  });

  it('un prefijo hacia la portada sin resto queda en «/»', () => {
    expect(new RedirectMatcher([rule('prefix', '/viejo', '/')]).match('/viejo')?.target).toBe('/');
  });

  it('con reglas duplicadas gana la primera exacta', () => {
    const duplicated = new RedirectMatcher([
      rule('exact', '/a', '/uno'),
      rule('exact', '/a', '/dos'),
    ]);
    expect(duplicated.match('/a')?.target).toBe('/uno');
  });
});

describe('query de la petición', () => {
  it.each([
    ['/es/x', '?utm=1', true, '/es/x?utm=1'],
    ['/es/x?type=chef', '?utm=1', true, '/es/x?type=chef&utm=1'],
    ['/es/x#arriba', 'utm=1', true, '/es/x?utm=1#arriba'],
    ['/es/x', '?utm=1', false, '/es/x'],
    ['/es/x', '', true, '/es/x'],
  ])('%s + %s (conservar %s) → %s', (target, search, preserve, expected) => {
    expect(withQuery(target, search, preserve)).toBe(expected);
  });
});

describe('validación de la instantánea', () => {
  it('acepta la forma de la API y rechaza lo demás', () => {
    expect(isRedirectSnapshot({ version: 'abc', rules: [rule('exact', '/a', '/b')] })).toBe(true);
    expect(isRedirectSnapshot({ version: 'abc', rules: [] })).toBe(true);
    expect(isRedirectSnapshot({ version: 1, rules: [] })).toBe(false);
    expect(
      isRedirectSnapshot({ version: 'a', rules: [{ m: 'otro', s: '/a', t: '', c: 301, q: true }] }),
    ).toBe(false);
    expect(isRedirectSnapshot(null)).toBe(false);
  });
});
