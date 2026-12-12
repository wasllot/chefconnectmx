<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared;

use App\Domain\Shared\InvariantError;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Money;
use App\Domain\Shared\RoundingMode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\DomainBuilders;
use TypeError;

final class MoneyTest extends TestCase
{
    #[Test]
    public function guarda_centavos_enteros_y_rechaza_flotantes(): void
    {
        $this->assertSame(1250, Money::fromCents(1250)->cents);

        // En PHP el tipo `int` de `fromCents` rechaza flotantes y NaN (con strict_types lanza TypeError).
        $this->expectException(TypeError::class);
        Money::fromCents(10.5);
    }

    #[Test]
    public function rechaza_nan_como_centavos(): void
    {
        $this->expectException(TypeError::class);
        Money::fromCents(NAN);
    }

    #[Test]
    public function rechaza_centavos_fuera_del_rango_de_enteros_seguros(): void
    {
        $this->assertSame(9_007_199_254_740_991, Money::fromCents(9_007_199_254_740_991)->cents);

        $this->expectException(InvariantError::class);
        Money::fromCents(9_007_199_254_740_992);
    }

    #[Test]
    public function convierte_pesos_a_centavos_sin_errores_de_coma_flotante(): void
    {
        $this->assertSame(1999, Money::pesos(19.99)->cents);
        $this->assertSame(30, Money::pesos(0.1)->add(Money::pesos(0.2))->cents);
        $this->assertSame(499_999, Money::pesos(4999.99)->cents);
        $this->assertSame(125_050, Money::pesos(1250.5)->cents);
        $this->assertSame(500_000, Money::pesos(5000)->cents);
    }

    #[Test]
    public function suma_resta_y_multiplica(): void
    {
        $this->assertSame(1550, Money::pesos(10)->add(Money::pesos(5.5))->cents);
        $this->assertSame(-200, Money::pesos(10)->subtract(Money::pesos(12))->cents);
        $this->assertSame(500_000, Money::pesos(1250)->times(4)->cents);

        // En PHP el factor es `int`: un factor fraccionario (1.5) ya no compila/ejecuta (TypeError).
        $this->expectException(TypeError::class);
        Money::pesos(1)->times(1.5);
    }

    #[Test]
    public function multiplicar_fuera_de_rango_lanza_una_violacion_de_invariante(): void
    {
        $this->expectException(InvariantError::class);
        Money::fromCents(9_007_199_254_740_991)->times(2);
    }

    #[Test]
    public function percentage_calcula_el_18_por_ciento_exacto(): void
    {
        $this->assertSame(90_000, Money::pesos(5000)->percentage(1800)->cents);
    }

    #[Test]
    public function percentage_redondea_mitades_hacia_arriba_por_defecto(): void
    {
        // 1 centavo al 50% = 0.5 → 1
        $this->assertSame(1, Money::fromCents(1)->percentage(5000)->cents);
        // 3 centavos al 18% = 0.54 → 1
        $this->assertSame(1, Money::fromCents(3)->percentage(1800)->cents);
        // 2 centavos al 18% = 0.36 → 0
        $this->assertSame(0, Money::fromCents(2)->percentage(1800)->cents);
    }

    #[Test]
    public function percentage_permite_elegir_floor_y_ceil(): void
    {
        $this->assertSame(0, Money::fromCents(3)->percentage(1800, RoundingMode::Floor)->cents);
        $this->assertSame(1, Money::fromCents(3)->percentage(1800, RoundingMode::Ceil)->cents);
        $this->assertSame(5000, Money::fromCents(10_001)->percentage(5000, RoundingMode::Floor)->cents);
        $this->assertSame(5001, Money::fromCents(10_001)->percentage(5000, RoundingMode::Ceil)->cents);
    }

    #[Test]
    public function percentage_es_exacto_con_montos_grandes_sin_perdida_de_precision(): void
    {
        $this->assertSame(180_000_000, Money::fromCents(999_999_999)->percentage(1800)->cents);
    }

    #[Test]
    public function percentage_es_exacto_aun_cuando_el_producto_intermedio_excede_64_bits(): void
    {
        $max = 9_007_199_254_740_991;

        $this->assertSame($max, Money::fromCents($max)->percentage(10_000)->cents);
        // 9 007 199 254 740 991 × 18% = 1 621 295 865 853 378.38 → 1 621 295 865 853 378
        $this->assertSame(1_621_295_865_853_378, Money::fromCents($max)->percentage(1800)->cents);
        $this->assertSame(1_621_295_865_853_379, Money::fromCents($max)->percentage(1800, RoundingMode::Ceil)->cents);
    }

    #[Test]
    public function compara_y_calcula_minimos_y_maximos(): void
    {
        $a = Money::pesos(10);
        $b = Money::pesos(20);

        $this->assertSame(-1, $a->compare($b));
        $this->assertSame(1, $b->compare($a));
        $this->assertSame(0, $a->compare(Money::pesos(10)));
        $this->assertSame($a, $a->min($b));
        $this->assertSame($b, $a->max($b));
        $this->assertTrue($a->equals(Money::pesos(10)));
        $this->assertTrue(Money::zero()->isZero());
        $this->assertTrue(Money::pesos(-1)->isNegative());
        $this->assertTrue(Money::pesos(1)->isPositive());
        $this->assertFalse(Money::zero()->isPositive());
    }

    #[Test]
    public function se_serializa_como_centavos(): void
    {
        $this->assertSame('{"total":500000}', json_encode(['total' => Money::pesos(5000)]));
    }

    #[Test]
    public function da_formato_de_moneda_por_idioma(): void
    {
        $this->assertStringContainsString('1,250.00', Money::pesos(1250)->format(Locale::Es));
        $this->assertStringContainsString('1,250.00', Money::pesos(1250)->format(Locale::En));
        // Como Intl.NumberFormat: es-MX usa "$" y en-US distingue el peso mexicano con "MX$".
        $this->assertSame('$1,250.00', Money::pesos(1250)->format());
        $this->assertSame('MX$1,250.00', Money::pesos(1250)->format(Locale::En));
        $this->assertSame('$1,234,567.05', Money::fromCents(123_456_705)->format());
        $this->assertSame('-$0.05', Money::fromCents(-5)->format());
        $this->assertSame('$0.00', Money::zero()->format());
    }

    #[Test]
    public function propiedad_percentage_nunca_excede_por_mas_de_un_centavo_al_valor_exacto(): void
    {
        $random = DomainBuilders::seededRandom(42);
        for ($i = 0; $i < 500; $i++) {
            $cents = (int) floor($random() * 5_000_000);
            $bps = (int) floor($random() * 10_001);
            $rounded = Money::fromCents($cents)->percentage($bps)->cents;

            // |redondeado − cents·bps/10000| ≤ 0.5 centavos, en enteros: |redondeado·10000 − cents·bps| ≤ 5000
            $this->assertLessThanOrEqual(5000, abs($rounded * 10_000 - $cents * $bps));
        }
    }
}
