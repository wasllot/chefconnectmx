<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\CancellationInput;
use App\Domain\Booking\CancellationOutcome;
use App\Domain\Booking\CancellationPolicy;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;
use App\Domain\Booking\NoChargeOutcome;
use App\Domain\Booking\OutcomeKind;
use App\Domain\Booking\RefundOutcome;
use App\Domain\Booking\RefundTier;
use App\Domain\Booking\RescheduleOutcome;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\AssertsInstants;
use Tests\Unit\Domain\Support\DomainBuilders as B;

final class CancellationPolicyTest extends TestCase
{
    use AssertsInstants;

    private BusinessRules $rules;

    private Money $total;

    private Money $fee;

    protected function setUp(): void
    {
        $this->rules = BusinessRules::defaults();
        $this->total = Money::pesos(5000);
        $this->fee = Money::pesos(200); // comisión de Mercado Pago
    }

    private function input(
        CancelledBy $party = CancelledBy::Diner,
        CancellationReason $reason = CancellationReason::Standard,
        bool $paid = true,
        ?Money $total = null,
        ?Money $gatewayFee = null,
        ?DateTimeImmutable $startsAt = null,
    ): CancellationInput {
        return new CancellationInput(
            party: $party,
            reason: $reason,
            paid: $paid,
            total: $total ?? $this->total,
            gatewayFee: $gatewayFee ?? $this->fee,
            startsAt: $startsAt ?? B::daysFromNow(30),
            cancelledAt: B::now(),
        );
    }

    private function asRefund(CancellationOutcome $outcome): RefundOutcome
    {
        $this->assertInstanceOf(RefundOutcome::class, $outcome, "se esperaba refund, llegó {$outcome->kind()->value}");
        $this->assertSame(OutcomeKind::Refund, $outcome->kind());

        return $outcome;
    }

    // ---- cancelación por el comensal (T&C v2) ----

    #[Test]
    public function mas_de_20_dias_reembolso_del_100_menos_la_comision_de_mercado_pago(): void
    {
        $outcome = $this->asRefund(CancellationPolicy::evaluate($this->input(startsAt: B::daysFromNow(21)), $this->rules));

        $this->assertSame(RefundTier::Full, $outcome->tier);
        $this->assertSame(480_000, $outcome->refund->cents); // $5,000 − $200
        $this->assertTrue($outcome->retained->isZero());
        $this->assertTrue($outcome->allyPayout->isZero());
        $this->assertTrue($outcome->commission->isZero());
        $this->assertSame(GatewayFeeBearer::Diner, $outcome->gatewayFeeBearer);
        $this->assertSame(CancelledBy::Diner, $outcome->party);
        $this->assertFalse($outcome->offerAlternativeAlly);
        $this->assertTrue($outcome->allyCharge->isZero());
    }

    #[Test]
    public function exactamente_20_dias_cae_en_el_tramo_del_50_el_100_exige_mas_de_20(): void
    {
        $outcome = $this->asRefund(CancellationPolicy::evaluate($this->input(startsAt: B::daysFromNow(20)), $this->rules));

        $this->assertSame(RefundTier::Partial, $outcome->tier);
    }

    #[Test]
    public function de_8_a_20_dias_reembolso_del_50_menos_la_comision_de_la_pasarela(): void
    {
        $outcome = $this->asRefund(CancellationPolicy::evaluate($this->input(startsAt: B::daysFromNow(10)), $this->rules));

        $this->assertSame(RefundTier::Partial, $outcome->tier);
        $this->assertSame(230_000, $outcome->refund->cents); // $2,500 − $200
        $this->assertSame(250_000, $outcome->retained->cents);
        // Lo retenido se reparte: 18% para ChefConnectMX y el resto para el aliado.
        $this->assertSame(45_000, $outcome->commission->cents);
        $this->assertSame(205_000, $outcome->allyPayout->cents);
        $this->assertSame(GatewayFeeBearer::Diner, $outcome->gatewayFeeBearer);
    }

    #[Test]
    public function siete_dias_o_menos_sin_reembolso_el_aliado_recibe_lo_retenido_menos_el_18(): void
    {
        $outcome = $this->asRefund(CancellationPolicy::evaluate($this->input(startsAt: B::daysFromNow(7)), $this->rules));

        $this->assertSame(RefundTier::None, $outcome->tier);
        $this->assertTrue($outcome->refund->isZero());
        $this->assertTrue($outcome->retained->equals($this->total));
        $this->assertSame(90_000, $outcome->commission->cents);
        $this->assertSame(410_000, $outcome->allyPayout->cents);
        // No hay reembolso del cual descontarla: la absorbe ChefConnectMX, nunca el aliado.
        $this->assertSame(GatewayFeeBearer::Platform, $outcome->gatewayFeeBearer);
    }

    #[Test]
    public function el_limite_de_8_dias_queda_en_el_tramo_parcial_mas_de_7_dias(): void
    {
        $outcome = $this->asRefund(CancellationPolicy::evaluate($this->input(startsAt: B::daysFromNow(8)), $this->rules));

        $this->assertSame(RefundTier::Partial, $outcome->tier);
    }

    #[Test]
    public function nunca_devuelve_un_reembolso_negativo_si_la_comision_excede_lo_reembolsable(): void
    {
        $outcome = $this->asRefund(CancellationPolicy::evaluate(
            $this->input(total: Money::pesos(100), gatewayFee: Money::pesos(300), startsAt: B::daysFromNow(30)),
            $this->rules,
        ));

        $this->assertFalse($outcome->refund->isNegative());
    }

    // ---- cancelación por el aliado ----

    #[Test]
    public function el_aliado_cancela_devuelve_el_100_al_comensal_y_le_cobra_la_comision_de_la_pasarela_al_aliado(): void
    {
        $outcome = $this->asRefund(CancellationPolicy::evaluate(
            $this->input(party: CancelledBy::Ally, startsAt: B::daysFromNow(2)),
            $this->rules,
        ));

        $this->assertSame(RefundTier::AllyFault, $outcome->tier);
        $this->assertTrue($outcome->refund->equals($this->total));
        $this->assertTrue($outcome->allyPayout->isZero());
        $this->assertTrue($outcome->allyCharge->equals($this->fee));
        $this->assertSame(GatewayFeeBearer::Ally, $outcome->gatewayFeeBearer);
        $this->assertTrue($outcome->offerAlternativeAlly);
        $this->assertSame(CancelledBy::Ally, $outcome->party);
    }

    #[Test]
    public function el_reembolso_total_no_depende_de_la_anticipacion(): void
    {
        foreach ([1, 10, 40] as $days) {
            $outcome = $this->asRefund(CancellationPolicy::evaluate(
                $this->input(party: CancelledBy::Ally, startsAt: B::daysFromNow($days)),
                $this->rules,
            ));

            $this->assertTrue($outcome->refund->equals($this->total));
        }
    }

    // ---- fuerza mayor y cancelaciones sin pago ----

    #[Test]
    public function por_fuerza_mayor_no_hay_reembolso_se_reprograma_sin_costo_dentro_de_6_meses(): void
    {
        $outcome = CancellationPolicy::evaluate(
            $this->input(reason: CancellationReason::ForceMajeure, startsAt: B::daysFromNow(1)),
            $this->rules,
        );

        $this->assertSame(OutcomeKind::Reschedule, $outcome->kind());
        $this->assertInstanceOf(RescheduleOutcome::class, $outcome);
        $this->assertInstant(new DateTimeImmutable('2027-07-10T18:00:00.000Z'), $outcome->rescheduleUntil);
    }

    #[Test]
    public function antes_de_pagar_no_hay_dinero_que_mover(): void
    {
        $outcome = CancellationPolicy::evaluate($this->input(paid: false), $this->rules);

        $this->assertSame(OutcomeKind::NoCharge, $outcome->kind());
        $this->assertInstanceOf(NoChargeOutcome::class, $outcome);
    }

    // ---- contabilidad de cancelaciones ----

    #[Test]
    public function propiedad_refund_mas_pago_al_aliado_mas_comision_es_igual_al_total_menos_la_comision_de_la_pasarela(): void
    {
        $random = B::seededRandom(2027);
        for ($i = 0; $i < 600; $i++) {
            $total = Money::fromCents(10_000 + (int) floor($random() * 3_000_000));
            $gatewayFee = $total->percentage((int) floor($random() * 600)); // hasta 6%
            $days = $random() * 40;
            $outcome = $this->asRefund(CancellationPolicy::evaluate(
                $this->input(total: $total, gatewayFee: $gatewayFee, startsAt: B::daysFromNow($days)),
                $this->rules,
            ));
            $outflows = $outcome->refund->add($outcome->allyPayout)->add($outcome->commission);
            $received = $total->subtract($gatewayFee);

            if ($outcome->refund->isPositive() || $outcome->retained->isZero()) {
                // La comisión de la pasarela salió del reembolso: las salidas cuadran con lo recibido.
                $this->assertSame($received->cents, $outflows->cents);
            } else {
                // Sin reembolso, la pasarela se paga de la comisión de ChefConnectMX.
                $this->assertSame($total->cents, $outflows->cents);
                $this->assertGreaterThanOrEqual(0, $outcome->commission->compare($gatewayFee));
            }
            $this->assertFalse($outcome->allyPayout->isNegative());
        }
    }

    // ---- serialización (para la columna JSON `bookings.cancellation`) ----

    #[Test]
    public function el_reembolso_se_serializa_y_se_rehidrata_sin_perder_nada(): void
    {
        $outcome = $this->asRefund(CancellationPolicy::evaluate($this->input(startsAt: B::daysFromNow(10)), $this->rules));

        $array = $outcome->toArray();
        $this->assertSame([
            'party' => 'diner',
            'tier' => 'partial',
            'refundCents' => 230_000,
            'retainedCents' => 250_000,
            'commissionCents' => 45_000,
            'allyPayoutCents' => 205_000,
            'allyChargeCents' => 0,
            'gatewayFeeBearer' => 'diner',
            'offerAlternativeAlly' => false,
        ], $array);
        $this->assertEquals($outcome, RefundOutcome::fromArray($array));
        $this->assertEquals($outcome, RefundOutcome::fromArray(json_decode((string) json_encode($outcome), true)));
    }
}
