<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\ClaimOutcome;
use App\Domain\Booking\ClaimResolutionPolicy;
use App\Domain\Rules\RiskRules;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Plazos y resultados tipificados de una reclamación (M-03). */
final class ClaimResolutionPolicyTest extends TestCase
{
    private static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso, new DateTimeZone('UTC'));
    }

    /** $7,800 pagados, $6,396 para el aliado, todo reembolsable salvo lo indicado. */
    private static function settle(ClaimOutcome $outcome, ?Money $amount = null, ?Money $charge = null, ?Money $refundable = null): Result
    {
        return ClaimResolutionPolicy::settle($outcome, $amount, $charge ?? Money::zero(), $refundable ?? Money::pesos(7800), Money::pesos(7800), Money::pesos(6396));
    }

    /** @param  Result<mixed>  $result */
    private static function code(Result $result): string
    {
        return $result->isOk() ? 'ok' : $result->error()->errorCode->value;
    }

    #[Test]
    public function el_aliado_tiene_48_horas_por_omision_y_el_plazo_es_configurable(): void
    {
        $opened = self::at('2027-01-10T18:00:00Z');

        $this->assertEquals(self::at('2027-01-12T18:00:00Z'), ClaimResolutionPolicy::allyResponseDeadline($opened, new RiskRules));
        $this->assertEquals(self::at('2027-01-11T18:00:00Z'), ClaimResolutionPolicy::allyResponseDeadline($opened, new RiskRules(claimAllyResponseHours: 24)));
    }

    #[Test]
    public function el_aliado_responde_una_sola_vez_con_la_reclamacion_abierta_y_antes_del_plazo(): void
    {
        $deadline = self::at('2027-01-12T18:00:00Z');
        $now = self::at('2027-01-11T10:00:00Z');

        $this->assertSame('ok', self::code(ClaimResolutionPolicy::canRespond(true, null, $deadline, $now)));
        $this->assertSame('ok', self::code(ClaimResolutionPolicy::canRespond(true, null, $deadline, $deadline)));
        $this->assertSame('claim_response_closed', self::code(ClaimResolutionPolicy::canRespond(true, null, $deadline, self::at('2027-01-12T18:00:00.001Z'))));
        $this->assertSame('claim_response_closed', self::code(ClaimResolutionPolicy::canRespond(true, $now, $deadline, $now)));
        $this->assertSame('claim_response_closed', self::code(ClaimResolutionPolicy::canRespond(false, null, $deadline, $now)));
    }

    #[Test]
    public function reembolso_parcial_con_descuento_al_aliado(): void
    {
        $settlement = self::settle(ClaimOutcome::PartialRefund, Money::pesos(1500), Money::pesos(1000))->unwrap();

        $this->assertSame(150_000, $settlement->refund->cents);
        $this->assertSame(100_000, $settlement->allyCharge->cents);
        $this->assertTrue($settlement->credit->isZero());
    }

    #[Test]
    public function reembolso_total_devuelve_lo_reembolsable_e_ignora_el_monto(): void
    {
        $settlement = self::settle(ClaimOutcome::FullRefund, Money::pesos(1), refundable: Money::pesos(5000))->unwrap();

        $this->assertSame(500_000, $settlement->refund->cents);
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::FullRefund, refundable: Money::zero())));
    }

    #[Test]
    public function el_parcial_no_pasa_de_lo_reembolsable_y_el_cargo_no_pasa_del_reembolso_ni_del_pago_del_aliado(): void
    {
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::PartialRefund)));
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::PartialRefund, Money::zero())));
        $this->assertSame('ok', self::code(self::settle(ClaimOutcome::PartialRefund, Money::pesos(3000), refundable: Money::pesos(3000))));
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::PartialRefund, Money::pesos(3000.01), refundable: Money::pesos(3000))));
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::PartialRefund, Money::pesos(100), Money::pesos(100.01))));
        $tooMuch = self::settle(ClaimOutcome::FullRefund, null, Money::pesos(6396.01));
        $this->assertSame('claim_resolution_invalid', self::code($tooMuch));
        $this->assertSame(['maxCents' => 639_600], $tooMuch->error()->details);
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::PartialRefund, Money::fromCents(-1))));
    }

    #[Test]
    public function credito_sin_cargo_y_sin_cambio_sin_montos(): void
    {
        $credit = self::settle(ClaimOutcome::Credit, Money::pesos(500))->unwrap();
        $this->assertSame(50_000, $credit->credit->cents);
        $this->assertTrue($credit->refund->isZero());
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::Credit)));
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::Credit, Money::pesos(7800.01))));
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::Credit, Money::pesos(500), Money::pesos(1))));

        $none = self::settle(ClaimOutcome::NoChange)->unwrap();
        $this->assertTrue($none->refund->isZero() && $none->credit->isZero() && $none->allyCharge->isZero());
        $this->assertSame('ok', self::code(self::settle(ClaimOutcome::NoChange, Money::zero())));
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::NoChange, Money::pesos(1))));
        $this->assertSame('claim_resolution_invalid', self::code(self::settle(ClaimOutcome::NoChange, null, Money::pesos(1))));
    }

    #[Test]
    public function solo_los_reembolsos_devuelven_dinero(): void
    {
        $this->assertTrue(ClaimOutcome::PartialRefund->refunds());
        $this->assertTrue(ClaimOutcome::FullRefund->refunds());
        $this->assertFalse(ClaimOutcome::Credit->refunds());
        $this->assertFalse(ClaimOutcome::NoChange->refunds());
    }
}
