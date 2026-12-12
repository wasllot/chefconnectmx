import { describe, expect, it } from 'vitest';
import { countSyllables } from './syllables';

/**
 * Banco de palabras con su número de sílabas fonéticas (núcleos vocálicos), que es lo que usan las fórmulas de
 * legibilidad. Cubre diptongos, triptongos, hiatos con y sin tilde, «h» intercalada, «y» vocal/consonante, «qu»/«gu»
 * y vocabulario del negocio.
 */
// prettier-ignore
const SPANISH: ReadonlyArray<readonly [string, number]> = [
  // Monosílabos
  ['a', 1], ['e', 1], ['o', 1], ['u', 1], ['y', 1], ['el', 1], ['la', 1], ['de', 1], ['en', 1], ['que', 1],
  ['qué', 1], ['cuál', 1], ['chef', 1], ['sol', 1], ['mar', 1], ['pan', 1], ['sal', 1], ['luz', 1], ['vez', 1],
  ['hoy', 1], ['muy', 1], ['rey', 1], ['ley', 1], ['hay', 1], ['buey', 1], ['huir', 1], ['yo', 1], ['ya', 1],
  ['pie', 1], ['dios', 1], ['fue', 1], ['tres', 1], ['bien', 1], ['cien', 1], ['mes', 1], ['seis', 1],
  // Dos sílabas
  ['casa', 2], ['perro', 2], ['cena', 2], ['mesa', 2], ['vino', 2], ['postre', 2], ['postres', 2], ['menú', 2],
  ['día', 2], ['país', 2], ['maíz', 2], ['raúl', 2], ['baúl', 2], ['reír', 2], ['oír', 2], ['río', 2], ['tío', 2],
  ['leer', 2], ['creer', 2], ['caer', 2], ['peor', 2], ['real', 2], ['cielo', 2], ['ciudad', 2], ['huevo', 2],
  ['hueso', 2], ['bueno', 2], ['nuevo', 2], ['puerta', 2], ['fiesta', 2], ['tiempo', 2], ['siete', 2],
  ['viaje', 2], ['agua', 2], ['guapo', 2], ['queso', 2], ['quiero', 2], ['ayer', 2], ['mayo', 2], ['playa', 2],
  ['joya', 2], ['búho', 2], ['euro', 2], ['auto', 2], ['aula', 2], ['causa', 2], ['oiga', 2], ['baile', 2],
  ['aire', 2], ['veinte', 2], ['boina', 2], ['ruido', 2], ['fluido', 2], ['chile', 2], ['huí', 2],
  ['pagar', 2], ['porque', 2], ['aunque', 2], ['también', 2], ['cuándo', 2], ['grupo', 2], ['evento', 3],
  ['pescado', 3], ['mariscos', 3], ['servicio', 3], ['cuidado', 3],
  // Tres o más
  ['comida', 3], ['privado', 3], ['poeta', 3], ['teatro', 3], ['maría', 3], ['guitarra', 3], ['pingüino', 3],
  ['cigüeña', 3], ['vergüenza', 3], ['uruguay', 3], ['paraguay', 3], ['chiita', 3], ['aliado', 3], ['bebida', 3],
  ['reservar', 3], ['además', 3], ['náutico', 3], ['sommelier', 3], ['cocina', 3], ['invitados', 4],
  ['sayulita', 4], ['aéreo', 4], ['océano', 4], ['mexicano', 4], ['cocinero', 4], ['mixólogo', 4],
  ['maridaje', 4], ['experiencia', 4], ['garantía', 4], ['ciudadano', 4], ['murciélago', 4], ['eucalipto', 4],
  ['friísimo', 4], ['zoológico', 5], ['oaxaca', 4], ['vallarta', 3], ['banderas', 3], ['bucerías', 4],
  ['degustación', 4], ['celebración', 4], ['restaurante', 4], ['inolvidable', 5], ['ingredientes', 4],
  ['temporada', 4], ['aniversario', 5], ['cumpleaños', 4], ['despedida', 4], ['romántica', 4],
  ['personalizado', 6], ['gastronomía', 5], ['verificados', 5], ['responsabilidad', 6],
  // Mayúsculas y números
  ['CHEF', 1], ['Navidad', 3], ['2027', 1],
];

// prettier-ignore
const ENGLISH: ReadonlyArray<readonly [string, number]> = [
  ['a', 1], ['the', 1], ['cat', 1], ['chef', 1], ['book', 1], ['wine', 1], ['make', 1], ['stone', 1],
  ['cooked', 1], ['makes', 1], ['young', 1], ['dinner', 2], ['private', 2], ['table', 2], ['simple', 2],
  ['people', 2], ['wanted', 2], ['dishes', 2], ['places', 2], ['really', 2], ['yellow', 2], ['question', 2],
  ['nation', 2], ['special', 2], ['menu', 2], ['tasting', 2], ['booking', 2], ['local', 2], ['pairing', 2],
  ['cocktail', 2], ['beautiful', 3], ['quality', 3], ['piano', 3], ['medium', 3], ['family', 3],
  ['sommelier', 3], ['mixologist', 4], ['reservation', 4], ['celebration', 4],
];

describe('sílabas en español', () => {
  it.each(SPANISH)('%s → %i', (word, expected) => {
    expect(countSyllables(word, 'es')).toBe(expected);
  });

  it('el banco tiene más de cien palabras', () => {
    expect(SPANISH.length).toBeGreaterThan(100);
  });
});

describe('sílabas en inglés (heurística)', () => {
  it.each(ENGLISH)('%s → %i', (word, expected) => {
    expect(countSyllables(word, 'en')).toBe(expected);
  });

  it('cualquier palabra cuenta al menos una sílaba', () => {
    for (const word of ['', '123', 'xyz', 'rhythm', "don't"]) {
      expect(countSyllables(word, 'en')).toBeGreaterThanOrEqual(1);
      expect(countSyllables(word, 'es')).toBeGreaterThanOrEqual(1);
    }
  });
});
