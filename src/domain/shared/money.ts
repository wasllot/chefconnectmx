import { InvariantError } from './errors';

export type RoundingMode = 'floor' | 'round' | 'ceil';

/** Divide dos enteros con redondeo exacto (sin errores de coma flotante). */
function divideRounded(numerator: bigint, denominator: bigint, mode: RoundingMode): bigint {
  const quotient = numerator / denominator; // trunca hacia cero
  const remainder = numerator % denominator;
  if (remainder === 0n) return quotient;

  const negative = numerator < 0n !== denominator < 0n;
  const floor = negative ? quotient - 1n : quotient;
  switch (mode) {
    case 'floor':
      return floor;
    case 'ceil':
      return floor + 1n;
    case 'round': {
      const twiceRemainder = (remainder < 0n ? -remainder : remainder) * 2n;
      const absDenominator = denominator < 0n ? -denominator : denominator;
      // Mitad hacia arriba (half-up).
      const roundUp =
        twiceRemainder > absDenominator || (twiceRemainder === absDenominator && !negative);
      return roundUp ? floor + 1n : floor;
    }
  }
}

/**
 * Dinero en pesos mexicanos, siempre en centavos enteros.
 * Inmutable. Nunca se usan flotantes para cálculos de dinero.
 */
export class Money {
  static readonly ZERO = new Money(0);

  private constructor(readonly cents: number) {}

  static fromCents(cents: number): Money {
    if (!Number.isSafeInteger(cents)) {
      throw new InvariantError('Money requiere centavos enteros', { cents });
    }
    return cents === 0 ? Money.ZERO : new Money(cents);
  }

  /** Conveniencia para tests y semillas: 1250.5 → 125050 centavos. */
  static pesos(pesos: number): Money {
    return Money.fromCents(Math.round(pesos * 100));
  }

  add(other: Money): Money {
    return Money.fromCents(this.cents + other.cents);
  }

  subtract(other: Money): Money {
    return Money.fromCents(this.cents - other.cents);
  }

  times(factor: number): Money {
    if (!Number.isSafeInteger(factor)) {
      throw new InvariantError('Money.times requiere un factor entero', { factor });
    }
    return Money.fromCents(this.cents * factor);
  }

  /** Aplica un porcentaje expresado en puntos base (1800 = 18%). */
  percentage(basisPoints: number, mode: RoundingMode = 'round'): Money {
    if (!Number.isSafeInteger(basisPoints)) {
      throw new InvariantError('basisPoints debe ser entero', { basisPoints });
    }
    const result = divideRounded(BigInt(this.cents) * BigInt(basisPoints), 10_000n, mode);
    return Money.fromCents(Number(result));
  }

  min(other: Money): Money {
    return this.cents <= other.cents ? this : other;
  }

  max(other: Money): Money {
    return this.cents >= other.cents ? this : other;
  }

  isZero(): boolean {
    return this.cents === 0;
  }

  isNegative(): boolean {
    return this.cents < 0;
  }

  isPositive(): boolean {
    return this.cents > 0;
  }

  equals(other: Money): boolean {
    return this.cents === other.cents;
  }

  compare(other: Money): -1 | 0 | 1 {
    return this.cents < other.cents ? -1 : this.cents > other.cents ? 1 : 0;
  }

  /** Para serializar en JSON/BD: siempre centavos. */
  toJSON(): number {
    return this.cents;
  }

  /** Valor en pesos solo para presentación (nunca para cálculos). */
  toPesos(): number {
    return this.cents / 100;
  }

  format(locale: 'es' | 'en' = 'es'): string {
    return new Intl.NumberFormat(locale === 'es' ? 'es-MX' : 'en-US', {
      style: 'currency',
      currency: 'MXN',
    }).format(this.toPesos());
  }
}
