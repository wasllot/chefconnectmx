import { describe, expect, it } from 'vitest';
import { ERROR_CODES } from '@/domain/shared/errors';
import { BOOKING_STATUSES } from '@/domain/booking/booking';
import { ALLY_TYPES } from '@/domain/ally/ally-type';
import en from '../../messages/en.json';
import es from '../../messages/es.json';
import enCms from '../../messages/en/cms.json';
import esCms from '../../messages/es/cms.json';
import enPanel from '../../messages/en/panel.json';
import esPanel from '../../messages/es/panel.json';
import enSeo from '../../messages/en/seo.json';
import esSeo from '../../messages/es/seo.json';

type Tree = { [key: string]: string | Tree };

/** Aplana el árbol de mensajes a rutas "a.b.c". */
function flatten(tree: Tree, prefix = ''): Record<string, string> {
  return Object.entries(tree).reduce<Record<string, string>>((acc, [key, value]) => {
    const path = prefix ? `${prefix}.${key}` : key;
    return typeof value === 'string'
      ? { ...acc, [path]: value }
      : { ...acc, ...flatten(value, path) };
  }, {});
}

// Archivo base + archivos por área (ver MESSAGE_AREAS en ./request.ts); cada área tiene una sola clave raíz propia.
const spanish = flatten({ ...es, ...esCms, ...esSeo, ...esPanel } as Tree);
const english = flatten({ ...en, ...enCms, ...enSeo, ...enPanel } as Tree);
const placeholders = (text: string) => [...text.matchAll(/\{(\w+)[,}]/g)].map((m) => m[1]!).sort();
const tags = (text: string) => [...text.matchAll(/<(\w+)>/g)].map((m) => m[1]!).sort();

describe('traducciones es / en', () => {
  it('ambos idiomas tienen exactamente las mismas claves', () => {
    expect(Object.keys(english).sort()).toEqual(Object.keys(spanish).sort());
  });

  it('ningún texto está vacío', () => {
    for (const [key, value] of [...Object.entries(spanish), ...Object.entries(english)]) {
      expect(value.trim(), key).not.toBe('');
    }
  });

  it('cada texto usa los mismos marcadores ({nombre}) y etiquetas (<terms>) en ambos idiomas', () => {
    for (const key of Object.keys(spanish)) {
      expect(placeholders(english[key]!), key).toEqual(placeholders(spanish[key]!));
      expect(tags(english[key]!), key).toEqual(tags(spanish[key]!));
    }
  });

  it('todo código de error de negocio tiene mensaje en español e inglés', () => {
    for (const code of ERROR_CODES) {
      expect(spanish[`errors.${code}`], `es: ${code}`).toBeTruthy();
      expect(english[`errors.${code}`], `en: ${code}`).toBeTruthy();
    }
  });

  it('todo estado de reserva tiene etiqueta y explicación', () => {
    for (const status of BOOKING_STATUSES) {
      expect(spanish[`status.${status}`], status).toBeTruthy();
      expect(spanish[`status.hint.${status}`], status).toBeTruthy();
      expect(english[`status.${status}`], status).toBeTruthy();
    }
  });

  it('todo tipo de aliado tiene nombre singular y plural', () => {
    for (const type of ALLY_TYPES) {
      expect(spanish[`allyTypes.${type}`]).toBeTruthy();
      expect(spanish[`allyTypes.${type}Plural`]).toBeTruthy();
      expect(english[`allyTypes.${type}`]).toBeTruthy();
    }
  });
});
