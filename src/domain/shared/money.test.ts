import { describe, expect, it } from 'vitest';
import { Money } from './money';
import { seededRandom } from '../../../tests/support/builders';

describe('Money', () => {
  it('guarda centavos enteros y rechaza flotantes', () => {
    expect(Money.fromCents(1250).cents).toBe(1250);
    expect(() => Money.fromCents(10.5)).toThrow();
    expect(() => Money.fromCents(Number.NaN)).toThrow();
  });

  it('convierte pesos a centavos sin errores de coma flotante', () => {
    expect(Money.pesos(19.99).cents).toBe(1999);
    expect(Money.pesos(0.1).add(Money.pesos(0.2)).cents).toBe(30);
  });

  it('suma, resta y multiplica', () => {
    expect(Money.pesos(10).add(Money.pesos(5.5)).cents).toBe(1550);
    expect(Money.pesos(10).subtract(Money.pesos(12)).cents).toBe(-200);
    expect(Money.pesos(1250).times(4).cents).toBe(500_000);
    expect(() => Money.pesos(1).times(1.5)).toThrow();
  });

  describe('percentage', () => {
    it('calcula el 18% exacto', () => {
      expect(Money.pesos(5000).percentage(1800).cents).toBe(90_000);
    });

    it('redondea mitades hacia arriba por defecto', () => {
      // 1 centavo al 50% = 0.5 → 1
      expect(Money.fromCents(1).percentage(5000).cents).toBe(1);
      // 3 centavos al 18% = 0.54 → 1
      expect(Money.fromCents(3).percentage(1800).cents).toBe(1);
      // 2 centavos al 18% = 0.36 → 0
      expect(Money.fromCents(2).percentage(1800).cents).toBe(0);
    });

    it('permite elegir floor y ceil', () => {
      expect(Money.fromCents(3).percentage(1800, 'floor').cents).toBe(0);
      expect(Money.fromCents(3).percentage(1800, 'ceil').cents).toBe(1);
      expect(Money.fromCents(10_001).percentage(5000, 'floor').cents).toBe(5000);
      expect(Money.fromCents(10_001).percentage(5000, 'ceil').cents).toBe(5001);
    });

    it('es exacto con montos grandes (sin pérdida de precisión)', () => {
      expect(Money.fromCents(999_999_999).percentage(1800).cents).toBe(180_000_000);
    });
  });

  it('compara y calcula mínimos y máximos', () => {
    const a = Money.pesos(10);
    const b = Money.pesos(20);
    expect(a.compare(b)).toBe(-1);
    expect(b.compare(a)).toBe(1);
    expect(a.compare(Money.pesos(10))).toBe(0);
    expect(a.min(b)).toBe(a);
    expect(a.max(b)).toBe(b);
    expect(a.equals(Money.pesos(10))).toBe(true);
  });

  it('se serializa como centavos', () => {
    expect(JSON.stringify({ total: Money.pesos(5000) })).toBe('{"total":500000}');
  });

  it('da formato de moneda por idioma', () => {
    expect(Money.pesos(1250).format('es')).toContain('1,250.00');
    expect(Money.pesos(1250).format('en')).toContain('1,250.00');
  });

  it('propiedad: percentage nunca excede por más de un centavo al valor exacto', () => {
    const random = seededRandom(42);
    for (let i = 0; i < 500; i++) {
      const cents = Math.floor(random() * 5_000_000);
      const bps = Math.floor(random() * 10_001);
      const exact = (cents * bps) / 10_000;
      const rounded = Money.fromCents(cents).percentage(bps).cents;
      expect(Math.abs(rounded - exact)).toBeLessThanOrEqual(0.5 + 1e-9);
    }
  });
});
