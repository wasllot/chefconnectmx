<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Risk;

use App\Domain\Risk\ActiveHold;
use App\Domain\Risk\ClabeChangePolicy;
use App\Domain\Risk\DisputePolicy;
use App\Domain\Risk\DisputeStatus;
use App\Domain\Risk\PayoutGate;
use App\Domain\Risk\PayoutHoldKind;
use App\Domain\Risk\PayoutRiskReason;
use App\Domain\Risk\PayoutRiskStatus;
use App\Domain\Rules\RiskRules;
use App\Domain\Shared\InvariantError;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Contracargos (M-04) y antifraude de la CLABE (M-06): reglas puras. */
final class RiskPoliciesTest extends TestCase
{
    private static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso, new DateTimeZone('UTC'));
    }

    #[Test]
    public function el_plazo_de_un_contracargo_es_de_10_dias_corridos_o_el_de_la_pasarela_si_es_menor(): void
    {
        $opened = self::at('2027-01-10T18:00:00Z');
        $rules = new RiskRules;

        $this->assertEquals(self::at('2027-01-20T18:00:00Z'), DisputePolicy::deadline($opened, null, $rules));
        $this->assertEquals(self::at('2027-01-15T00:00:00Z'), DisputePolicy::deadline($opened, self::at('2027-01-15T00:00:00Z'), $rules));
        $this->assertEquals(self::at('2027-01-20T18:00:00Z'), DisputePolicy::deadline($opened, self::at('2027-02-01T00:00:00Z'), $rules));
        $this->assertEquals(self::at('2027-01-17T18:00:00Z'), DisputePolicy::deadline($opened, null, new RiskRules(disputeResponseDays: 7)));
        $this->assertSame(-1.5, DisputePolicy::hoursLeft(self::at('2027-01-10T18:00:00Z'), self::at('2027-01-10T19:30:00Z')));
    }

    #[Test]
    public function transiciones_de_un_contracargo(): void
    {
        $this->assertTrue(DisputePolicy::transition(DisputeStatus::Open, DisputeStatus::Submitted)->isOk());
        $this->assertTrue(DisputePolicy::transition(DisputeStatus::Open, DisputeStatus::Lost)->isOk());
        $this->assertTrue(DisputePolicy::transition(DisputeStatus::Submitted, DisputeStatus::Won)->isOk());
        $this->assertSame('invalid_transition', DisputePolicy::transition(DisputeStatus::Submitted, DisputeStatus::Open)->error()->errorCode->value);
        $this->assertTrue(DisputePolicy::transition(DisputeStatus::Won, DisputeStatus::Lost)->isErr());
        $this->assertTrue(DisputePolicy::transition(DisputeStatus::Open, DisputeStatus::Open)->isErr());
        $this->assertSame([DisputeStatus::Open, DisputeStatus::Submitted], DisputeStatus::active());
        $this->assertFalse(DisputeStatus::Lost->isActive());
    }

    #[Test]
    public function la_primera_clabe_o_la_misma_no_retienen_y_un_cambio_retiene_72_horas(): void
    {
        $now = self::at('2027-01-10T18:00:00Z');
        $rules = new RiskRules;

        $first = ClabeChangePolicy::decide(false, 0, $now, $rules);
        $this->assertNull($first->holdUntil);
        $this->assertFalse($first->blockForReview);

        $change = ClabeChangePolicy::decide(true, 0, $now, $rules);
        $this->assertEquals(self::at('2027-01-13T18:00:00Z'), $change->holdUntil);
        $this->assertFalse($change->blockForReview);
        $this->assertSame(1, $change->changesInWindow);
        $this->assertEquals(self::at('2026-12-11T18:00:00Z'), ClabeChangePolicy::windowStart($now, $rules));
    }

    #[Test]
    public function mas_de_dos_cambios_en_la_ventana_bloquean_hasta_revision(): void
    {
        $now = self::at('2027-01-10T18:00:00Z');

        $this->assertFalse(ClabeChangePolicy::decide(true, 1, $now, new RiskRules)->blockForReview);
        $this->assertTrue(ClabeChangePolicy::decide(true, 2, $now, new RiskRules)->blockForReview);
        $this->assertTrue(ClabeChangePolicy::decide(true, 1, $now, new RiskRules(clabeVelocityMaxChanges: 1))->blockForReview);
        $this->assertSame('7771', ClabeChangePolicy::last4('002010077777777771'));
        $this->assertSame('002', ClabeChangePolicy::bankCode('002010077777777771'));
    }

    #[Test]
    public function el_semaforo_de_pagos_bloquea_por_lista_y_velocidad_y_retiene_por_cambio_reciente(): void
    {
        $now = self::at('2027-01-10T18:00:00Z');
        $hold = static fn (string $id, PayoutHoldKind $kind, ?string $until): ActiveHold => new ActiveHold($id, $kind, $until === null ? null : self::at($until), $now);

        $this->assertSame(PayoutRiskStatus::Clear, PayoutGate::evaluate([], false, $now)->status);
        $this->assertSame(PayoutRiskStatus::Clear, PayoutGate::evaluate([$hold('h1', PayoutHoldKind::ClabeChange, '2027-01-10T18:00:00Z')], false, $now)->status, 'cumplida');

        $held = PayoutGate::evaluate([
            $hold('h1', PayoutHoldKind::ClabeChange, '2027-01-12T00:00:00Z'),
            $hold('h2', PayoutHoldKind::ClabeChange, '2027-01-13T00:00:00Z'),
        ], false, $now);
        $this->assertSame(PayoutRiskStatus::Held, $held->status);
        $this->assertSame('h2', $held->holdId, 'manda la que termina más tarde');
        $this->assertEquals(self::at('2027-01-13T00:00:00Z'), $held->heldUntil);
        $this->assertSame(['reason' => 'clabe_change', 'until' => '2027-01-13T00:00:00.000Z'], PayoutGate::check($held)->error()->details);
        $this->assertSame('payout_on_hold', PayoutGate::check($held)->error()->errorCode->value);

        $velocity = PayoutGate::evaluate([$hold('h1', PayoutHoldKind::ClabeChange, '2027-01-12T00:00:00Z'), $hold('h3', PayoutHoldKind::Velocity, null)], false, $now);
        $this->assertSame(PayoutRiskStatus::Blocked, $velocity->status);
        $this->assertSame(PayoutRiskReason::Velocity, $velocity->reason);
        $this->assertSame('payout_blocked', PayoutGate::check($velocity)->error()->errorCode->value);

        $listed = PayoutGate::evaluate([], true, $now);
        $this->assertSame(PayoutRiskReason::Blocklist, $listed->reason);
        $this->assertNull($listed->holdId);
        $this->assertTrue(PayoutGate::check(PayoutGate::evaluate([], false, $now))->isOk());
    }

    #[Test]
    public function las_reglas_tienen_valores_por_omision_y_rechazan_ajustes_invalidos(): void
    {
        $rules = RiskRules::create();
        $this->assertSame([48, 5, 10, 72, 2, 30], [
            $rules->claimAllyResponseHours, $rules->claimEvidenceMaxFiles, $rules->disputeResponseDays,
            $rules->clabeChangeHoldHours, $rules->clabeVelocityMaxChanges, $rules->clabeVelocityWindowDays,
        ]);
        $this->assertSame(24, RiskRules::create(claimAllyResponseHours: 24)->claimAllyResponseHours);

        $this->expectException(InvariantError::class);
        new RiskRules(disputeResponseDays: 0);
    }
}
