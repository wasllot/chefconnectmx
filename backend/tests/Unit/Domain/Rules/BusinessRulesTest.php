<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Rules;

use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\InvariantError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class BusinessRulesTest extends TestCase
{
    #[Test]
    public function los_valores_por_defecto_son_los_de_la_especificacion(): void
    {
        $rules = BusinessRules::defaults();

        $this->assertSame(1800, $rules->commissionBps);
        $this->assertSame(48, $rules->minLeadTimeHours);
        $this->assertSame(24, $rules->responseWindowHours);
        $this->assertSame(72, $rules->urgentThresholdHours);
        $this->assertSame(6, $rules->urgentWindowHours);
        $this->assertSame(48, $rules->payoutDelayHours);
        $this->assertSame(1, $rules->claimWindowHours->noncompliance);
        $this->assertSame(24, $rules->claimWindowHours->health);
        $this->assertSame(24, $rules->claimWindowHours->damage);
        $this->assertSame(20, $rules->cancellation->fullRefundMoreThanDays);
        $this->assertSame(7, $rules->cancellation->partialRefundMoreThanDays);
        $this->assertSame(5000, $rules->cancellation->partialRefundBps);
        $this->assertSame(6, $rules->cancellation->rescheduleWindowMonths);
        $this->assertSame(3, $rules->packages->min);
        $this->assertSame(4, $rules->packages->max);
        $this->assertSame(2, $rules->ally->minExperienceYears);
        $this->assertSame(80, $rules->ally->bioWords->min);
        $this->assertSame(120, $rules->ally->bioWords->max);
        $this->assertSame(3, $rules->ally->minGalleryPhotos);
        $this->assertSame(2, $rules->ally->warningsBeforeRemoval);
        $this->assertSame(GatewayFeeBearer::Platform, $rules->gatewayFeeOnFulfilledBooking);
        $this->assertEquals($rules, new BusinessRules);
    }

    #[Test]
    public function create_sin_ajustes_o_con_nulls_da_los_valores_por_defecto(): void
    {
        $this->assertEquals(BusinessRules::defaults(), BusinessRules::create());
        $this->assertEquals(BusinessRules::defaults(), BusinessRules::create(null, null));
        // Las variables de entorno vacías llegan como cadena vacía
        $this->assertEquals(BusinessRules::defaults(), BusinessRules::create(null, ''));
    }

    #[Test]
    public function create_aplica_la_comision_y_quien_absorbe_la_pasarela(): void
    {
        $rules = BusinessRules::create(commissionBps: 1500, gatewayFeeOnFulfilledBooking: 'ally');

        $this->assertSame(1500, $rules->commissionBps);
        $this->assertSame(GatewayFeeBearer::Ally, $rules->gatewayFeeOnFulfilledBooking);
        $this->assertSame(48, $rules->minLeadTimeHours);
    }

    #[Test]
    public function la_pasarela_en_una_reserva_cumplida_solo_la_absorbe_la_plataforma_o_el_aliado(): void
    {
        $this->expectException(InvariantError::class);
        BusinessRules::create(null, 'diner');
    }

    #[Test]
    public function un_valor_desconocido_para_quien_absorbe_la_pasarela_lanza(): void
    {
        $this->expectException(InvariantError::class);
        BusinessRules::create(null, 'nadie');
    }

    #[Test]
    public function from_overrides_combina_en_profundidad_sin_perder_el_resto(): void
    {
        $rules = BusinessRules::fromOverrides([
            'minLeadTimeHours' => 24,
            'cancellation' => ['partialRefundBps' => 4000],
            'ally' => ['bioWords' => ['min' => 50]],
            'packages' => ['max' => 6],
        ]);

        $this->assertSame(24, $rules->minLeadTimeHours);
        $this->assertSame(4000, $rules->cancellation->partialRefundBps);
        $this->assertSame(20, $rules->cancellation->fullRefundMoreThanDays);
        $this->assertSame(50, $rules->ally->bioWords->min);
        $this->assertSame(120, $rules->ally->bioWords->max);
        $this->assertSame(2, $rules->ally->minExperienceYears);
        $this->assertSame(3, $rules->packages->min);
        $this->assertSame(6, $rules->packages->max);
        $this->assertSame(1800, $rules->commissionBps);
    }

    #[Test]
    public function un_ajuste_desconocido_o_de_tipo_equivocado_lanza(): void
    {
        foreach ([
            ['minLeadTime' => 24],
            ['cancellation' => ['noExiste' => 1]],
            ['minLeadTimeHours' => '24'],
            ['cancellation' => 5],
        ] as $overrides) {
            try {
                BusinessRules::fromOverrides($overrides);
                $this->fail('Debía lanzar para '.json_encode($overrides));
            } catch (InvariantError) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function el_rango_de_enteros_sabe_si_contiene_un_valor(): void
    {
        $range = BusinessRules::defaults()->packages;

        $this->assertFalse($range->contains(2));
        $this->assertTrue($range->contains(3));
        $this->assertTrue($range->contains(4));
        $this->assertFalse($range->contains(5));
    }
}
