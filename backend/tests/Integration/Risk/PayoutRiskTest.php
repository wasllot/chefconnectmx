<?php

declare(strict_types=1);

namespace Tests\Integration\Risk;

use App\Application\Actor;
use App\Application\UseCases\PayoutRisk\GetPayoutRisk;
use App\Application\UseCases\PayoutRisk\ManageClabeBlocklist;
use App\Application\UseCases\PayoutRisk\ReleasePayoutHold;
use App\Application\UseCases\PayoutRisk\ReleasePayoutHoldInput;
use App\Application\UseCases\Studio\SetPayoutAccount;
use App\Application\UseCases\Studio\SetPayoutAccountInput;
use App\Domain\Risk\PayoutRiskReason;
use App\Domain\Risk\PayoutRiskStatus;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;

/** Antifraude de la CLABE (M-06): retención tras cambiarla, regla de velocidad, lista de bloqueo y pagos rechazados con causa. */
final class PayoutRiskTest extends RiskTestCase
{
    private const THIRD_CLABE = '072180001234567897';

    private const FOURTH_CLABE = '646180157000000004';

    /** @return Result<null> */
    private function setClabe(string $clabe, ?Actor $actor = null): Result
    {
        return $this->service(SetPayoutAccount::class)->execute(new SetPayoutAccountInput($actor ?? $this->world->actors['ally'], $clabe));
    }

    private function payoutStatus(): PayoutRiskStatus
    {
        return $this->service(GetPayoutRisk::class)->forAlly($this->world->actors['ally'])->unwrap()->risk->status;
    }

    public function test_la_primera_clabe_no_retiene_nada_ni_capturar_la_misma_otra_vez(): void
    {
        $this->assertSame('ok', self::code($this->setClabe(self::CLABE)));
        $this->assertSame('ok', self::code($this->setClabe('0020 1007 7777 7777 71')));

        $this->assertSame(PayoutRiskStatus::Clear, $this->payoutStatus());
        $this->assertSame(0, DB::table('payout_holds')->count());
        $this->assertSame([], $this->riskNotifier->types());
        $change = DB::table('clabe_changes')->sole();
        $this->assertSame('7771', $change->last4);
        $this->assertSame('002', $change->bank_code);
        $this->assertNull($change->previous_last4);
        $this->assertSame(64, strlen((string) $change->fingerprint));
        $this->assertStringNotContainsString(self::CLABE, json_encode(DB::table('clabe_changes')->get()) ?: '');
    }

    public function test_cambiar_la_clabe_retiene_el_siguiente_pago_72_horas_y_avisa_al_aliado(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->completedBooking();
        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $this->setClabe(self::CLABE);

        $this->assertSame('ok', self::code($this->setClabe(self::OTHER_CLABE)));

        $view = $this->service(GetPayoutRisk::class)->forAlly($this->world->actors['ally'])->unwrap();
        $this->assertSame(PayoutRiskStatus::Held, $view->risk->status);
        $this->assertSame(PayoutRiskReason::ClabeChange, $view->risk->reason);
        $this->assertEquals(MexicoTime::addHours($this->clock->now(), 72), $view->risk->heldUntil);
        $this->assertSame('7899', $view->clabeLast4);
        $this->assertSame(1, $view->changesInWindow);
        $notice = $this->riskNotifier->last('clabeChanged');
        $this->assertSame('7899', $notice['last4'] ?? null);
        $this->assertFalse($notice['blocked'] ?? true);
        $this->assertSame('mariana.ortega@example.test', $notice['ally']->email ?? null);

        $held = $this->registerPayout([$bookingId]);
        $this->assertSame('payout_on_hold', self::code($held));
        $this->assertSame('clabe_change', $held->error()->details['reason'] ?? null);
        $this->assertSame('completed', $this->bookingStatus($bookingId), 'nada se liquida mientras está retenido');

        $this->clock->advanceHours(72);
        $this->assertSame(PayoutRiskStatus::Clear, $this->payoutStatus());
        $this->assertSame('ok', self::code($this->registerPayout([$bookingId])));
    }

    public function test_mas_de_dos_cambios_en_30_dias_bloquean_los_pagos_hasta_que_el_administrador_lo_revisa(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->completedBooking();
        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $this->setClabe(self::CLABE);
        $this->setClabe(self::OTHER_CLABE);
        $this->setClabe(self::THIRD_CLABE);
        $this->assertSame(PayoutRiskStatus::Held, $this->payoutStatus());

        $this->setClabe(self::FOURTH_CLABE);

        $this->assertSame(PayoutRiskStatus::Blocked, $this->payoutStatus());
        $this->assertTrue($this->riskNotifier->last('clabeChanged')['blocked'] ?? false);
        $this->clock->advanceHours(80);
        $blocked = $this->registerPayout([$bookingId]);
        $this->assertSame('payout_blocked', self::code($blocked));
        $this->assertSame(['reason' => 'velocity'], $blocked->error()->details);

        // El administrador la ve en la lista de retenidos y la libera tras revisarla.
        $flagged = $this->service(GetPayoutRisk::class)->flagged($this->world->actors['admin'])->unwrap();
        $this->assertCount(1, $flagged);
        $holdId = (string) $flagged[0]->risk->holdId;
        $release = fn (string $note, string $who = 'admin') => $this->service(ReleasePayoutHold::class)->execute(new ReleasePayoutHoldInput($holdId, $this->world->actors[$who], $note));
        $this->assertSame('forbidden', self::code($release('Confirmado', 'ally')));
        $this->assertSame('validation_failed', self::code($release('')));
        $this->assertSame('ok', self::code($release('Confirmé por teléfono que ella cambió la cuenta')));
        $this->assertSame('invalid_transition', self::code($release('Otra vez')));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'payout_hold.release')->count());

        $this->assertSame(PayoutRiskStatus::Clear, $this->payoutStatus());
        $this->assertSame([], $this->service(GetPayoutRisk::class)->flagged($this->world->actors['admin'])->unwrap());
        $this->assertSame('ok', self::code($this->registerPayout([$bookingId])));
    }

    public function test_la_lista_de_bloqueo_impide_registrar_la_clabe_y_bloquea_al_aliado_que_ya_la_tiene(): void
    {
        $blocklist = $this->service(ManageClabeBlocklist::class);
        $admin = $this->world->actors['admin'];
        $this->setClabe(self::CLABE);

        $this->assertSame('forbidden', self::code($blocklist->add($this->world->actors['ally'], self::OTHER_CLABE, 'Fraude reportado')));
        $this->assertSame('invalid_clabe', self::code($blocklist->add($admin, '002010077777777772', 'Fraude reportado')));
        $this->assertSame('validation_failed', self::code($blocklist->add($admin, self::OTHER_CLABE, '')));
        $id = $blocklist->add($admin, self::OTHER_CLABE, 'Cuenta usada en un fraude')->unwrap();
        $this->assertSame('validation_failed', self::code($blocklist->add($admin, self::OTHER_CLABE, 'Repetida')));

        $entries = $blocklist->list($admin)->unwrap();
        $this->assertCount(1, $entries);
        $this->assertSame(['012', '7899'], [$entries[0]->bankCode, $entries[0]->last4]);
        $this->assertSame(0, DB::table('clabe_blocklist')->where('reason', 'like', '%'.self::OTHER_CLABE.'%')->count());

        $this->assertSame('clabe_blocked', self::code($this->setClabe(self::OTHER_CLABE)));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'ally.payout_account_blocked')->count());
        $this->assertSame('7771', $this->service(GetPayoutRisk::class)->forAlly($this->world->actors['ally'])->unwrap()->clabeLast4, 'la CLABE vigente no cambia');

        // Si la CLABE vigente entra a la lista, el aliado queda bloqueado (aunque no haya cambiado nada).
        $blocklist->add($admin, self::CLABE, 'Reportada por el banco');
        $view = $this->service(GetPayoutRisk::class)->forAlly($this->world->actors['ally'])->unwrap();
        $this->assertSame(PayoutRiskStatus::Blocked, $view->risk->status);
        $this->assertSame(PayoutRiskReason::Blocklist, $view->risk->reason);
        $this->assertCount(1, $this->service(GetPayoutRisk::class)->flagged($admin)->unwrap());

        $this->assertSame('ok', self::code($blocklist->remove($admin, $id)));
        $this->assertSame('not_found', self::code($blocklist->remove($admin, $id)));
    }

    public function test_el_estado_de_pagos_lo_ve_el_aliado_dueno_o_el_administrador(): void
    {
        $risk = $this->service(GetPayoutRisk::class);

        $this->assertSame('ok', self::code($risk->forAlly($this->world->actors['admin'], $this->world->allyId)));
        $this->assertSame('forbidden', self::code($risk->forAlly($this->world->actors['ally'], $this->world->otherAllyId)));
        $this->assertSame('not_found', self::code($risk->forAlly($this->world->actors['diner'])));
        $this->assertSame('forbidden', self::code($risk->flagged($this->world->actors['ally'])));
    }
}
