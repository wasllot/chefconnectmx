import { describe, expect, it } from 'vitest';
import { TITLE_MAX_WIDTH_PX, textWidth, truncateToLength, truncateToWidth } from './pixel-width';

describe('ancho en píxeles (Arial)', () => {
  it('mide con los avances de Arial a 20 px', () => {
    // «a» = 1139/2048 em → 11.1 px a 20 px; «i» = 455/2048 → 4.4 px; «W» = 1933/2048 → 18.9 px.
    expect(textWidth('a')).toBeCloseTo(11.1, 1);
    expect(textWidth('i')).toBeCloseTo(4.4, 1);
    expect(textWidth('W')).toBeCloseTo(18.9, 1);
    expect(textWidth('')).toBe(0);
  });

  it('las letras con tilde miden como su base y lo desconocido como una minúscula media', () => {
    expect(textWidth('á')).toBe(textWidth('a'));
    expect(textWidth('Ñ')).toBe(textWidth('N'));
    expect(textWidth('漢')).toBe(textWidth('a'));
  });

  it('escala con el tamaño de letra', () => {
    expect(textWidth('Chef privado', 10)).toBeCloseTo(textWidth('Chef privado', 20) / 2, 0);
  });

  it('un título típico cabe en 600 px y uno largo no', () => {
    expect(textWidth('Chef privado en Sayulita · ChefConnectMX')).toBeLessThan(TITLE_MAX_WIDTH_PX);
    expect(
      textWidth(
        'Chef privado en Sayulita para cenas románticas, aniversarios y bodas · ChefConnectMX',
      ),
    ).toBeGreaterThan(TITLE_MAX_WIDTH_PX);
  });
});

describe('recorte por ancho', () => {
  it('no toca lo que cabe', () => {
    expect(truncateToWidth('Chef privado', 600)).toEqual({
      text: 'Chef privado',
      truncated: false,
    });
  });

  it('recorta con «…» sin pasar del ancho y de preferencia en un espacio', () => {
    const long =
      'Chef privado en Sayulita para cenas románticas, aniversarios, bodas pequeñas y fiestas · ChefConnectMX';
    const cut = truncateToWidth(long, 600);
    expect(cut.truncated).toBe(true);
    expect(cut.text.endsWith(' …')).toBe(true);
    expect(textWidth(cut.text)).toBeLessThanOrEqual(600);
    expect(long.startsWith(cut.text.slice(0, -2))).toBe(true);
    expect(cut.text.slice(0, -2)).not.toMatch(/[\s,]$/);
  });

  it('corta a media palabra si no hay espacio cerca', () => {
    const cut = truncateToWidth('Supercalifragilisticoespialidoso'.repeat(3), 200);
    expect(cut.truncated).toBe(true);
    expect(textWidth(cut.text)).toBeLessThanOrEqual(200);
  });
});

describe('recorte por caracteres', () => {
  it('corta la descripción cerca de 156 caracteres', () => {
    const text = `${'palabra '.repeat(30)}`.trim();
    const cut = truncateToLength(text, 156);
    expect(cut.truncated).toBe(true);
    expect(cut.text.length).toBeLessThanOrEqual(158);
    expect(truncateToLength('corta', 156)).toEqual({ text: 'corta', truncated: false });
  });
});
