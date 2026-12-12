import { describe, expect, it } from 'vitest';
import {
  containsKeyphrase,
  countPhrase,
  findPhrase,
  fold,
  foldedWords,
  keyphraseOccurrences,
  parseKeyphrase,
  sameWord,
  sentences,
  words,
} from './text';

describe('fold', () => {
  it('quita tildes y mayúsculas pero conserva la ñ', () => {
    expect(fold('Cena Romántica en Bucerías')).toBe('cena romantica en bucerias');
    expect(fold('AÑO NUEVO, Niño')).toBe('año nuevo, niño');
    expect(fold('Pingüino')).toBe('pinguino');
    expect(fold('chef’s table')).toBe("chef's table");
  });
});

describe('palabras y oraciones', () => {
  it('cuenta palabras con guion y apóstrofo como una', () => {
    expect(words('Un chef-sommelier y la chef’s table, 3 platos.')).toEqual([
      'Un',
      'chef-sommelier',
      'y',
      'la',
      'chef’s',
      'table',
      '3',
      'platos',
    ]);
  });

  it('divide oraciones por puntuación final seguida de mayúscula, ¿ o ¡', () => {
    expect(sentences('Reserva hoy. Paga en línea. ¿Tienes dudas? ¡Escríbenos!')).toEqual([
      'Reserva hoy.',
      'Paga en línea.',
      '¿Tienes dudas?',
      '¡Escríbenos!',
    ]);
  });

  it('no corta en abreviaturas, decimales ni minúsculas tras el punto', () => {
    expect(sentences('El Sr. López cocina. Cuesta 3.5 veces menos.')).toEqual([
      'El Sr. López cocina.',
      'Cuesta 3.5 veces menos.',
    ]);
    expect(sentences('Ver www.sitio.com para más. Gracias')).toEqual([
      'Ver www.sitio.com para más.',
      'Gracias',
    ]);
  });

  it('cada salto de línea cierra la oración', () => {
    expect(sentences('Primera línea\nSegunda línea')).toEqual(['Primera línea', 'Segunda línea']);
  });

  it('en inglés también', () => {
    expect(sentences('Book a chef. Mr. Smith cooks! Is it great? Yes.')).toEqual([
      'Book a chef.',
      'Mr. Smith cooks!',
      'Is it great?',
      'Yes.',
    ]);
  });
});

describe('formas plurales simples', () => {
  it.each([
    ['postres', 'postre'],
    ['ciudades', 'ciudad'],
    ['luces', 'luz'],
    ['chefs', 'chef'],
    ['cenas', 'cena'],
    ['privados', 'privado'],
    ['intereses', 'interes'],
  ])('es: %s ~ %s', (a, b) => {
    expect(sameWord(a, b, 'es')).toBe(true);
    expect(sameWord(b, a, 'es')).toBe(true);
  });

  it.each([
    ['dinners', 'dinner'],
    ['dishes', 'dish'],
    ['parties', 'party'],
    ["chef's", 'chef'],
  ])('en: %s ~ %s', (a, b) => {
    expect(sameWord(a, b, 'en')).toBe(true);
  });

  it('no confunde palabras distintas', () => {
    expect(sameWord('casa', 'caso', 'es')).toBe(false);
    expect(sameWord('mes', 'me', 'es')).toBe(false);
    expect(sameWord('glass', 'glas', 'en')).toBe(false);
  });
});

describe('frase clave', () => {
  it('separa palabras de contenido de las vacías', () => {
    const keyphrase = parseKeyphrase('Chef privado en Sayulita', 'es')!;
    expect(keyphrase.words).toEqual(['chef', 'privado', 'en', 'sayulita']);
    expect(keyphrase.content).toEqual(['chef', 'privado', 'sayulita']);
    expect(keyphrase.exact).toBe(false);
  });

  it('entre comillas exige la frase exacta', () => {
    const keyphrase = parseKeyphrase('“cena privada”', 'es')!;
    expect(keyphrase.exact).toBe(true);
    expect(containsKeyphrase(foldedWords('privada la cena'), keyphrase, 'es')).toBe(false);
    expect(containsKeyphrase(foldedWords('Una cena privada'), keyphrase, 'es')).toBe(true);
  });

  it('vacía o solo signos = sin frase clave', () => {
    expect(parseKeyphrase('', 'es')).toBeNull();
    expect(parseKeyphrase('  ¿? ', 'es')).toBeNull();
    expect(parseKeyphrase(null, 'en')).toBeNull();
  });

  it('si todas son palabras vacías, cuentan todas', () => {
    expect(parseKeyphrase('para ti', 'es')!.content).toEqual(['para', 'ti']);
  });

  it('busca la frase tolerando tildes, mayúsculas y plurales', () => {
    const keyphrase = parseKeyphrase('chef privado', 'es')!;
    const tokens = foldedWords('Los CHEFS PRIVADOS de Bucerías');
    expect(findPhrase(tokens, keyphrase, 'es')).toBe(1);
    expect(countPhrase(foldedWords('chef privado y otro chef privado'), keyphrase, 'es')).toBe(2);
  });

  it('cuenta apariciones como el mínimo entre sus palabras de contenido', () => {
    const keyphrase = parseKeyphrase('cena romántica', 'es')!;
    const tokens = foldedWords('Una cena romántica, otra cena y una velada romántica.');
    expect(keyphraseOccurrences(tokens, keyphrase, 'es')).toBe(2);
    expect(keyphraseOccurrences(foldedWords('solo cena'), keyphrase, 'es')).toBe(0);
  });
});
