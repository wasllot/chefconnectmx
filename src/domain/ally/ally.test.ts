import { describe, expect, it } from 'vitest';
import { allyTypeFromUrlSegment, allyTypeUrlSegment } from './ally-type';
import { countWords } from './ally-profile';

describe('conteo de palabras de la biografía', () => {
  it('ignora espacios repetidos y saltos de línea', () => {
    expect(countWords('  uno   dos\ntres ')).toBe(3);
    expect(countWords('   ')).toBe(0);
  });
});

describe('URLs por tipo de aliado', () => {
  it('usa el segmento de cada idioma y resuelve ambos', () => {
    expect(allyTypeUrlSegment('mixologist', 'es')).toBe('mixologo');
    expect(allyTypeUrlSegment('mixologist', 'en')).toBe('mixologist');
    expect(allyTypeFromUrlSegment('mixologo')).toBe('mixologist');
    expect(allyTypeFromUrlSegment('Mixologist')).toBe('mixologist');
    expect(allyTypeFromUrlSegment('sommelier')).toBe('sommelier');
    expect(allyTypeFromUrlSegment('plomero')).toBeNull();
  });
});
