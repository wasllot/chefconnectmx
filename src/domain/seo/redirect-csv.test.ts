import { describe, expect, it } from 'vitest';
import { MAX_IMPORT_ROWS, parseCsv, readRedirectCsv } from './redirect-csv';

describe('parseCsv', () => {
  it('respeta comillas, comillas escapadas y saltos de línea dentro de comillas', () => {
    expect(parseCsv('a,"b,c","d ""e"""\r\n"f\ng",h', ',')).toEqual([
      ['a', 'b,c', 'd "e"'],
      ['f\ng', 'h'],
    ]);
  });

  it('con punto y coma', () => {
    expect(parseCsv('a;b;c\n', ';')).toEqual([['a', 'b', 'c']]);
  });
});

describe('readRedirectCsv', () => {
  it('sin encabezado: source,target,code', () => {
    const result = readRedirectCsv(
      '/our-chefs/,/es/allies?type=chef,301\n/register/,/es/register,',
    );
    expect(result.ok).toBe(true);
    if (!result.ok) return;
    expect(result.hasHeader).toBe(false);
    expect(result.rows).toEqual([
      {
        line: 1,
        source: '/our-chefs/',
        target: '/es/allies?type=chef',
        statusCode: 301,
        matchType: 'exact',
        preserveQuery: true,
        note: null,
      },
      {
        line: 2,
        source: '/register/',
        target: '/es/register',
        statusCode: 301,
        matchType: 'exact',
        preserveQuery: true,
        note: null,
      },
    ]);
  });

  it('con encabezado en español, BOM, punto y coma y columnas en otro orden', () => {
    const csv =
      '﻿destino;origen;tipo;conservar_query;nota;código\n/es/x;/viejo;prefix;no;migración;308\n';
    const result = readRedirectCsv(csv);
    expect(result.ok).toBe(true);
    if (!result.ok) return;
    expect(result.delimiter).toBe(';');
    expect(result.hasHeader).toBe(true);
    expect(result.rows[0]).toEqual({
      line: 2,
      source: '/viejo',
      target: '/es/x',
      statusCode: 308,
      matchType: 'prefix',
      preserveQuery: false,
      note: 'migración',
    });
  });

  it('el archivo exportado por la API se puede volver a leer', () => {
    const exported =
      '﻿source,target,code,type,preserve_query,active,origin,hits,note\r\n/es/a,/es/b,301,exact,1,1,manual,0,\r\n/viejo,,410,exact,0,1,import,3,borrada\r\n';
    const result = readRedirectCsv(exported);
    expect(result.ok && result.rows.map((r) => [r.source, r.statusCode, r.preserveQuery])).toEqual([
      ['/es/a', 301, true],
      ['/viejo', 410, false],
    ]);
  });

  it('reporta errores por línea sin detener las demás', () => {
    const csv = [
      'source,target,code,type',
      '/a,/b,abc,exact',
      '/c,/d,301,fuzzy',
      ',/e,301,exact',
      '/f,,301,exact',
      '/g,/h,999,exact',
      '/ok,/destino,302,regex',
    ].join('\n');
    const result = readRedirectCsv(csv);
    expect(result.ok).toBe(true);
    if (!result.ok) return;
    expect(result.errors).toEqual([
      { line: 2, problem: 'invalidCode', value: 'abc' },
      { line: 3, problem: 'invalidType', value: 'fuzzy' },
      { line: 4, problem: 'missingSource', value: '' },
      { line: 5, problem: 'missingTarget', value: '' },
      { line: 6, problem: 'invalidCode', value: '999' },
    ]);
    expect(result.rows.map((r) => r.source)).toEqual(['/ok']);
  });

  it('ignora filas vacías y rechaza un archivo vacío', () => {
    expect(readRedirectCsv('\n\n , \n')).toEqual({ ok: false, problem: 'empty' });
    const result = readRedirectCsv('/a,/b\n\n/c,/d\n');
    expect(result.ok && result.rows.length).toBe(2);
  });

  it('rechaza más filas de las permitidas', () => {
    const csv = Array.from({ length: MAX_IMPORT_ROWS + 1 }, (_, i) => `/a${i},/b`).join('\n');
    expect(readRedirectCsv(csv)).toEqual({ ok: false, problem: 'tooManyRows' });
  });
});
