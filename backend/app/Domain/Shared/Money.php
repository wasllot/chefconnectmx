<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use JsonSerializable;

/**
 * Dinero en pesos mexicanos, siempre en centavos enteros.
 *
 * Inmutable. Nunca se usan flotantes para cálculos de dinero: todo el cálculo (incluido el porcentaje)
 * es aritmética entera. Los centavos se limitan al rango de enteros seguros de JavaScript
 * (±9 007 199 254 740 991) para que el valor viaje sin pérdida en el JSON del API y en el front.
 */
final readonly class Money implements JsonSerializable
{
    /** Mayor entero que JavaScript representa sin pérdida (`Number.MAX_SAFE_INTEGER`). */
    private const MAX_SAFE_CENTS = 9_007_199_254_740_991;

    private const BASIS_POINTS_DENOMINATOR = 10_000;

    private function __construct(public int $cents) {}

    /** Cero pesos (equivale a `Money.ZERO` del TS; una clase `readonly` no puede tener propiedades estáticas). */
    public static function zero(): self
    {
        return new self(0);
    }

    public static function fromCents(int $cents): self
    {
        if ($cents > self::MAX_SAFE_CENTS || $cents < -self::MAX_SAFE_CENTS) {
            throw new InvariantError('Money requiere centavos enteros', ['cents' => $cents]);
        }

        return new self($cents);
    }

    /**
     * Conveniencia para pruebas y semillas: 1250.5 → 125050 centavos. Es la única puerta por la que
     * entra un flotante, y se redondea como `Math.round` (mitades hacia arriba); no usar en cálculos.
     */
    public static function pesos(int|float $pesos): self
    {
        $scaled = $pesos * 100;
        if (is_int($scaled)) {
            return self::fromCents($scaled);
        }
        if (! is_finite($scaled) || abs($scaled) > self::MAX_SAFE_CENTS) {
            throw new InvariantError('Money requiere centavos enteros', ['pesos' => $pesos]);
        }

        $floor = floor($scaled);
        $rounded = $scaled - $floor >= 0.5 ? $floor + 1.0 : $floor;

        return self::fromCents((int) $rounded);
    }

    public function add(self $other): self
    {
        return self::fromCents($this->cents + $other->cents);
    }

    public function subtract(self $other): self
    {
        return self::fromCents($this->cents - $other->cents);
    }

    public function times(int $factor): self
    {
        $product = self::multiply($this->cents, $factor);
        if ($product === null) {
            throw new InvariantError('Money.times desbordó el rango de enteros', ['factor' => $factor]);
        }

        return self::fromCents($product);
    }

    /**
     * Aplica un porcentaje expresado en puntos base (1800 = 18%).
     *
     * El redondeo es el del código TS (BigInt): `Round` es mitad hacia arriba. Se hace con enteros de 64 bits;
     * si el producto intermedio los excediera (montos de billones de pesos) se descompone el monto en
     * `cuotas de 10 000 centavos + resto`, que da el mismo resultado exacto sin usar flotantes.
     */
    public function percentage(int $basisPoints, RoundingMode $mode = RoundingMode::Round): self
    {
        if ($basisPoints > self::MAX_SAFE_CENTS || $basisPoints < -self::MAX_SAFE_CENTS) {
            throw new InvariantError('basisPoints debe ser entero', ['basisPoints' => $basisPoints]);
        }

        $product = self::multiply($this->cents, $basisPoints);
        if ($product !== null) {
            return self::fromCents(self::divideRounded($product, self::BASIS_POINTS_DENOMINATOR, $mode));
        }

        $whole = intdiv($this->cents, self::BASIS_POINTS_DENOMINATOR);
        $rest = $this->cents % self::BASIS_POINTS_DENOMINATOR;
        $wholeProduct = self::multiply($whole, $basisPoints);
        $restProduct = self::multiply($rest, $basisPoints);
        if ($wholeProduct === null || $restProduct === null) {
            throw new InvariantError('Money.percentage desbordó el rango de enteros', [
                'cents' => $this->cents,
                'basisPoints' => $basisPoints,
            ]);
        }

        return self::fromCents($wholeProduct + self::divideRounded($restProduct, self::BASIS_POINTS_DENOMINATOR, $mode));
    }

    public function min(self $other): self
    {
        return $this->cents <= $other->cents ? $this : $other;
    }

    public function max(self $other): self
    {
        return $this->cents >= $other->cents ? $this : $other;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    public function isNegative(): bool
    {
        return $this->cents < 0;
    }

    public function isPositive(): bool
    {
        return $this->cents > 0;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    /** -1, 0 o 1 según este monto sea menor, igual o mayor que el otro. */
    public function compare(self $other): int
    {
        return $this->cents <=> $other->cents;
    }

    /** Para serializar en JSON/BD: siempre centavos. */
    public function jsonSerialize(): int
    {
        return $this->cents;
    }

    /** Valor en pesos solo para presentación (nunca para cálculos). */
    public function toPesos(): float
    {
        return $this->cents / 100;
    }

    /**
     * Moneda con formato como `Intl.NumberFormat` (MXN): `$1,250.00` en español (es-MX) y `MX$1,250.00` en inglés (en-US).
     * No usa la extensión `intl` (no es obligatoria en el servidor).
     */
    public function format(Locale $locale = Locale::Es): string
    {
        $absolute = abs($this->cents);
        $pesos = number_format(intdiv($absolute, 100), 0, '.', ',');
        $cents = str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
        $symbol = $locale === Locale::Es ? '$' : 'MX$';

        return ($this->cents < 0 ? '-' : '').$symbol.$pesos.'.'.$cents;
    }

    /**
     * Producto entero de 64 bits, o `null` si pudiera desbordar (comprobación conservadora previa a multiplicar:
     * PHP convertiría el resultado en flotante sin avisar).
     */
    private static function multiply(int $a, int $b): ?int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }
        if ($b > self::MAX_SAFE_CENTS || $b < -self::MAX_SAFE_CENTS) {
            return null;
        }

        return abs($a) > intdiv(PHP_INT_MAX, abs($b)) ? null : $a * $b;
    }

    /** Divide dos enteros con redondeo exacto (sin errores de coma flotante). Misma lógica que el TS. */
    private static function divideRounded(int $numerator, int $denominator, RoundingMode $mode): int
    {
        $quotient = intdiv($numerator, $denominator); // trunca hacia cero
        $remainder = $numerator % $denominator;
        if ($remainder === 0) {
            return $quotient;
        }

        $negative = ($numerator < 0) !== ($denominator < 0);
        $floor = $negative ? $quotient - 1 : $quotient;

        return match ($mode) {
            RoundingMode::Floor => $floor,
            RoundingMode::Ceil => $floor + 1,
            RoundingMode::Round => self::roundsUp($remainder, $denominator, $negative) ? $floor + 1 : $floor,
        };
    }

    /** Mitad hacia arriba (half-up), idéntico al TS. */
    private static function roundsUp(int $remainder, int $denominator, bool $negative): bool
    {
        $twiceRemainder = abs($remainder) * 2;
        $absDenominator = abs($denominator);

        return $twiceRemainder > $absDenominator || ($twiceRemainder === $absDenominator && ! $negative);
    }
}
