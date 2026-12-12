import { describe, expect, it } from 'vitest';
import { formatTimeOfDay, parseTimeOfDay } from './availability';

describe('parseTimeOfDay', () => {
  it('convierte HH:mm y HH:mm:ss a minutos', () => {
    expect(parseTimeOfDay('17:30')).toBe(1050);
    expect(parseTimeOfDay('24:00')).toBe(1440);
    expect(parseTimeOfDay('09:00:00')).toBe(540);
  });

  it('rechaza valores inválidos', () => {
    expect(parseTimeOfDay('25:00')).toBeNull();
    expect(parseTimeOfDay('abc')).toBeNull();
  });
});

describe('formatTimeOfDay', () => {
  it('es la inversa de parseTimeOfDay', () => {
    for (const value of ['00:00', '09:05', '17:30', '24:00'])
      expect(formatTimeOfDay(parseTimeOfDay(value)!)).toBe(value);
  });
});
