<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Rules;

use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\InvariantError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Plazo de reembolso de la pasarela (P-03): una regla informativa y configurable como las demás. */
final class RefundProcessingDaysTest extends TestCase
{
    #[Test]
    public function por_defecto_es_de_5_a_10_dias_habiles(): void
    {
        $rules = BusinessRules::defaults();

        $this->assertSame(5, $rules->refundProcessingBusinessDays->min);
        $this->assertSame(10, $rules->refundProcessingBusinessDays->max);
    }

    #[Test]
    public function se_ajusta_con_las_demas_reglas(): void
    {
        $rules = BusinessRules::fromOverrides(['refundProcessingBusinessDays' => ['max' => 15]]);

        $this->assertSame(5, $rules->refundProcessingBusinessDays->min);
        $this->assertSame(15, $rules->refundProcessingBusinessDays->max);
    }

    #[Test]
    public function rechaza_claves_desconocidas_o_tipos_equivocados(): void
    {
        $this->expectException(InvariantError::class);

        BusinessRules::fromOverrides(['refundProcessingBusinessDays' => ['days' => 5]]);
    }

    #[Test]
    public function rechaza_un_valor_que_no_es_entero(): void
    {
        $this->expectException(InvariantError::class);

        BusinessRules::fromOverrides(['refundProcessingBusinessDays' => ['min' => '5']]);
    }
}
