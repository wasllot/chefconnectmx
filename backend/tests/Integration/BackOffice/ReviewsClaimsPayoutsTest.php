<?php

declare(strict_types=1);

namespace Tests\Integration\BackOffice;

use App\Application\Actor;
use App\Application\Ports\PaymentRepository;
use App\Application\Ports\RefundRepository;
use App\Application\ReadModels\CatalogReader;
use App\Application\ReadModels\ReviewView;
use App\Application\UseCases\Claims\OpenClaim;
use App\Application\UseCases\Claims\OpenClaimInput;
use App\Application\UseCases\Claims\ResolveClaim;
use App\Application\UseCases\Claims\ResolveClaimInput;
use App\Application\UseCases\Money\CreateManualRefund;
use App\Application\UseCases\Money\CreateManualRefundInput;
use App\Application\UseCases\Money\RegisterPayout;
use App\Application\UseCases\Money\RegisterPayoutInput;
use App\Application\UseCases\Money\RegisterPayoutOutput;
use App\Application\UseCases\Reviews\ModerateReview;
use App\Application\UseCases\Reviews\ModerateReviewInput;
use App\Application\UseCases\Reviews\SubmitReview;
use App\Application\UseCases\Reviews\SubmitReviewInput;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/** Reseñas, reclamaciones, reembolsos manuales y liquidaciones (porta `tests/integration/reviews-claims-payouts.test.ts`). */
final class ReviewsClaimsPayoutsTest extends BackOfficeTestCase
{
    /** @return Result<null> */
    private function review(string $bookingId, Actor $actor, int|float $rating, ?string $comment = null): Result
    {
        return $this->service(SubmitReview::class)->execute(new SubmitReviewInput($bookingId, $actor, $rating, $comment));
    }

    // ---- reseñas --------------------------------------------------------------------------------

    public function test_el_comensal_califica_una_reserva_concluida_y_la_resena_aparece_con_su_nombre_abreviado(): void
    {
        ['bookingId' => $bookingId] = $this->completedBooking();

        $result = $this->review($bookingId, $this->world->actors['diner'], 5, '  Una noche perfecta  ');
        $this->assertTrue($result->isOk());

        $profile = $this->service(CatalogReader::class)->getProfile(AllyType::Chef, 'mariana-ortega');
        $this->assertNotNull($profile);
        $this->assertSame(
            [['rating' => 5, 'comment' => 'Una noche perfecta', 'reviewerName' => 'Valeria M.']],
            array_map(static fn (ReviewView $r): array => [
                'rating' => $r->rating,
                'comment' => $r->comment,
                'reviewerName' => $r->reviewerName,
            ], $profile->reviews),
        );
        $this->assertEquals(5, $profile->rating?->average);
        $this->assertSame(1, $profile->rating?->count);
    }

    public function test_no_se_puede_resenar_dos_veces_antes_de_concluir_por_otra_persona_ni_con_calificacion_invalida(): void
    {
        $pending = $this->paidBooking();
        $this->assertSame('review_not_allowed', self::code($this->review($pending['bookingId'], $this->world->actors['diner'], 4)));

        $this->clock->set(MexicoTime::addMinutes($pending['endsAt'], 1));
        $this->completeFinishedBookings();
        $bookingId = $pending['bookingId'];

        $this->assertSame('review_not_allowed', self::code($this->review($bookingId, $this->world->actors['otherDiner'], 4)));
        $this->assertSame('invalid_rating', self::code($this->review($bookingId, $this->world->actors['diner'], 6)));
        $this->assertSame('invalid_rating', self::code($this->review($bookingId, $this->world->actors['diner'], 4.5)));
        $this->assertSame('ok', self::code($this->review($bookingId, $this->world->actors['diner'], 4)));
        $this->assertSame('review_not_allowed', self::code($this->review($bookingId, $this->world->actors['diner'], 5)));
        $this->assertSame('not_found', self::code($this->review('00000000-0000-4000-8000-0000000000dd', $this->world->actors['diner'], 5)));
    }

    public function test_el_administrador_oculta_una_resena_que_incumple_los_tyc_y_queda_en_la_bitacora(): void
    {
        ['bookingId' => $bookingId] = $this->completedBooking();
        $this->review($bookingId, $this->world->actors['diner'], 1, 'Texto ofensivo');
        $reviewId = (string) DB::table('reviews')->value('id');
        $moderate = fn (string $id, bool $visible, Actor $actor) => $this->service(ModerateReview::class)->execute(
            new ModerateReviewInput($id, $visible, $actor),
        );

        $this->assertSame('forbidden', self::code($moderate($reviewId, false, $this->world->actors['ally'])));
        $this->assertSame('ok', self::code($moderate($reviewId, false, $this->world->actors['admin'])));

        $this->assertCount(0, $this->service(CatalogReader::class)->getProfile(AllyType::Chef, 'mariana-ortega')->reviews ?? [1]);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'review.hide')->count());
        // Ocultar una reseña ya oculta no es "no existe" (MySQL cuenta filas cambiadas, no encontradas).
        $this->assertSame('ok', self::code($moderate($reviewId, false, $this->world->actors['admin'])));
        $this->assertSame('not_found', self::code($moderate('00000000-0000-4000-8000-0000000000dd', true, $this->world->actors['admin'])));
    }

    // ---- reclamaciones --------------------------------------------------------------------------

    /** @return Result<string> */
    private function openClaim(string $bookingId, Actor $actor, ClaimType $type, string $description): Result
    {
        return $this->service(OpenClaim::class)->execute(new OpenClaimInput($bookingId, $actor, $type, $description));
    }

    public function test_un_incumplimiento_se_reclama_dentro_de_la_hora_siguiente_al_servicio_salud_y_danos_dentro_de_24_horas(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $open = fn (ClaimType $type) => $this->openClaim($bookingId, $this->world->actors['diner'], $type, 'La cena no se realizó como se acordó.');

        $this->clock->set(MexicoTime::addMinutes($endsAt, 30));
        $this->assertSame('ok', self::code($open(ClaimType::Noncompliance)));

        $this->clock->set(MexicoTime::addHours($endsAt, 2));
        $this->assertSame('claim_window_closed', self::code($open(ClaimType::Noncompliance)));
        $this->assertSame('ok', self::code($open(ClaimType::Health)));

        $this->clock->set(MexicoTime::addHours($endsAt, 25));
        $this->assertSame('claim_window_closed', self::code($open(ClaimType::Damage)));
        $this->assertCount(2, array_filter($this->accountNotifier->types(), static fn (string $t): bool => $t === 'claimOpened'));
    }

    public function test_exige_ser_el_comensal_de_la_reserva_y_describir_lo_ocurrido(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 10));
        $description = 'El aliado nunca llegó al evento.';

        $this->assertSame('forbidden', self::code($this->openClaim($bookingId, $this->world->actors['otherDiner'], ClaimType::Noncompliance, $description)));
        $this->assertSame('forbidden', self::code($this->openClaim($bookingId, $this->world->actors['ally'], ClaimType::Noncompliance, $description)));
        $this->assertSame('validation_failed', self::code($this->openClaim($bookingId, $this->world->actors['diner'], ClaimType::Noncompliance, 'mal')));
        $this->assertSame('not_found', self::code($this->openClaim('00000000-0000-4000-8000-0000000000dd', $this->world->actors['diner'], ClaimType::Noncompliance, $description)));
    }

    public function test_no_se_puede_reclamar_antes_de_que_empiece_el_servicio(): void
    {
        ['bookingId' => $bookingId] = $this->paidBooking();

        $result = $this->openClaim($bookingId, $this->world->actors['diner'], ClaimType::Noncompliance, 'Reclamo anticipado sin sentido');

        $this->assertSame('claim_window_closed', self::code($result));
    }

    public function test_una_reclamacion_abierta_retiene_el_pago_al_aliado_hasta_que_el_administrador_la_resuelve(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->paidBooking();
        $this->clock->set(MexicoTime::addMinutes($endsAt, 20));
        $opened = $this->openClaim($bookingId, $this->world->actors['diner'], ClaimType::Noncompliance, 'La cena terminó antes de lo acordado.');
        $this->assertTrue($opened->isOk(), 'debía abrirse');
        $claimId = $opened->value();
        $this->completeFinishedBookings();

        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $payout = fn () => $this->service(RegisterPayout::class)->execute(new RegisterPayoutInput(
            allyId: $this->world->allyId,
            bookingIds: [$bookingId],
            transferReference: 'SPEI-123456',
            actor: $this->world->actors['admin'],
        ));
        $this->assertSame('payout_not_due', self::code($payout()));

        $resolve = fn (Actor $actor, string $resolution) => $this->service(ResolveClaim::class)->execute(
            new ResolveClaimInput($claimId, $actor, $resolution),
        );
        $this->assertSame('forbidden', self::code($resolve($this->world->actors['ally'], 'Todo en orden')));
        $this->assertSame('validation_failed', self::code($resolve($this->world->actors['admin'], 'no')));
        $this->assertSame('ok', self::code($resolve($this->world->actors['admin'], 'Sin incumplimiento comprobado')));
        $this->assertSame('invalid_transition', self::code($resolve($this->world->actors['admin'], 'Otra vez')));
        $this->assertContains('claimResolved', $this->accountNotifier->types());

        $this->assertSame('ok', self::code($payout()));
    }

    // ---- reembolsos manuales --------------------------------------------------------------------

    /** @return array{bookingId: string, folio: string, endsAt: DateTimeImmutable, paymentId: string} */
    private function paidWithPayment(): array
    {
        $created = $this->completedBooking();
        $payment = $this->service(PaymentRepository::class)->findApprovedFor($created['bookingId']);
        $this->assertNotNull($payment);

        return [...$created, 'paymentId' => $payment->id];
    }

    /** @return Result<string> */
    private function manualRefund(string $bookingId, string $paymentId, Money $amount, string $reason, ?Actor $actor = null): Result
    {
        return $this->service(CreateManualRefund::class)->execute(new CreateManualRefundInput(
            bookingId: $bookingId,
            paymentId: $paymentId,
            amount: $amount,
            reason: $reason,
            actor: $actor ?? $this->world->actors['admin'],
        ));
    }

    public function test_el_administrador_devuelve_parte_del_pago_por_una_reclamacion_sin_cambiar_el_estado_de_la_reserva(): void
    {
        ['bookingId' => $bookingId, 'paymentId' => $paymentId] = $this->paidWithPayment();

        $created = $this->manualRefund($bookingId, $paymentId, Money::pesos(1000), 'Servicio incompleto');
        $this->assertTrue($created->isOk(), 'debía crearse');
        $refund = DB::table('refunds')->where('id', $created->value())->first();
        $this->assertSame('manual:Servicio incompleto', $refund?->reason);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'refund.create')->count());

        $executed = $this->executeRefund($created->value(), $this->world->actors['admin']);
        $this->assertTrue($executed->isOk());
        $this->assertCount(1, $this->gateway->refunds);
        $this->assertSame(100_000, $this->gateway->refunds[0]['amount']->cents);
        $this->assertSame('completed', $this->bookingStatus($bookingId));
    }

    public function test_nunca_se_devuelve_mas_de_lo_pagado_sumando_los_reembolsos_anteriores(): void
    {
        ['bookingId' => $bookingId, 'paymentId' => $paymentId] = $this->paidWithPayment();
        $refund = fn (float|int $pesos) => $this->manualRefund($bookingId, $paymentId, Money::pesos($pesos), 'Ajuste acordado');

        $this->assertSame('ok', self::code($refund(5000)));
        $excess = $refund(2800.01); // 5,000 + 2,800.01 > 7,800
        $this->assertSame('refund_not_applicable', self::code($excess));
        $this->assertSame(['paidCents' => 780_000, 'requestedCents' => 500_000], $excess->error()->details);
        $this->assertSame('ok', self::code($refund(2800)));
    }

    public function test_solo_el_administrador_con_monto_y_motivo_validos_sobre_un_pago_de_esa_reserva(): void
    {
        ['bookingId' => $bookingId, 'paymentId' => $paymentId] = $this->paidWithPayment();
        $other = $this->paidBooking(self::localAt(33));

        $this->assertSame('forbidden', self::code($this->manualRefund($bookingId, $paymentId, Money::pesos(100), 'Cortesía comercial', $this->world->actors['diner'])));
        $this->assertSame('validation_failed', self::code($this->manualRefund($bookingId, $paymentId, Money::zero(), 'Cortesía comercial')));
        $this->assertSame('validation_failed', self::code($this->manualRefund($bookingId, $paymentId, Money::pesos(100), '')));
        $this->assertSame('not_found', self::code($this->manualRefund($bookingId, '00000000-0000-4000-8000-0000000000dd', Money::pesos(100), 'Cortesía comercial')));
        // Un pago de otra reserva tampoco corresponde.
        $this->assertSame('not_found', self::code($this->manualRefund($other['bookingId'], $paymentId, Money::pesos(100), 'Cortesía comercial')));
    }

    public function test_devuelve_un_pago_duplicado_que_quedo_marcado_como_anomalia(): void
    {
        ['bookingId' => $bookingId, 'folio' => $folio] = $this->submitAcceptAndPay();
        $this->gateway->givenPayment(externalReference: $folio, providerPaymentId: 'MP-DUP', amount: Money::pesos(7800));
        $this->assertSame('flagged', $this->processPayment('MP-DUP'));

        $duplicate = DB::table('payments')->select(['id', 'anomaly'])->where('provider_payment_id', 'MP-DUP')->first();
        $this->assertSame('duplicate_payment', $duplicate?->anomaly);

        $created = $this->manualRefund($bookingId, (string) $duplicate->id, Money::pesos(7800), 'Pago duplicado');
        $this->assertTrue($created->isOk(), 'debía crearse');
        $this->assertSame('ok', self::code($this->executeRefund($created->value(), $this->world->actors['admin'])));
        $this->assertSame('confirmed', $this->bookingStatus($bookingId));
    }

    // ---- liquidaciones --------------------------------------------------------------------------

    /**
     * @param  list<string>  $bookingIds
     * @return Result<RegisterPayoutOutput>
     */
    private function register(array $bookingIds, ?Actor $actor = null, string $reference = 'SPEI-998877', ?string $allyId = null): Result
    {
        return $this->service(RegisterPayout::class)->execute(new RegisterPayoutInput(
            allyId: $allyId ?? $this->world->allyId,
            bookingIds: $bookingIds,
            transferReference: $reference,
            actor: $actor ?? $this->world->actors['admin'],
        ));
    }

    public function test_paga_al_aliado_total_menos_18_por_ciento_a_las_48_horas_del_servicio_y_deja_la_reserva_liquidada(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->completedBooking();

        $this->clock->set(MexicoTime::addHours($endsAt, 47));
        $this->assertSame('payout_not_due', self::code($this->register([$bookingId])));

        $this->clock->set(MexicoTime::addHours($endsAt, 48));
        $result = $this->register([$bookingId]);
        $this->assertSame(639_600, $result->value()->net->cents); // $7,800 − 18 % = $6,396
        $this->assertSame(639_600, $result->value()->gross->cents);
        $this->assertTrue($result->value()->deductions->isZero());

        $this->assertSame('settled', $this->bookingStatus($bookingId));
        $payout = DB::table('payouts')->first();
        $this->assertSame(639_600, (int) $payout?->amount_cents);
        $this->assertSame('SPEI-998877', $payout?->transfer_reference);
        $this->assertContains('payoutRegistered', $this->accountNotifier->types());
        $this->assertSame(639_600, $this->accountNotifier->last('payoutRegistered')['amount']->cents ?? null);
    }

    public function test_no_liquida_dos_veces_la_misma_reserva_ni_una_de_otro_aliado_ni_sin_ser_administrador(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->completedBooking();
        $this->clock->set(MexicoTime::addHours($endsAt, 49));

        $this->assertSame('forbidden', self::code($this->register([$bookingId], $this->world->actors['ally'])));
        $this->assertSame('forbidden', self::code($this->register([$bookingId], reference: 'SPEI-1', allyId: $this->world->otherAllyId)));
        $this->assertSame('ok', self::code($this->register([$bookingId])));
        $this->assertSame('payout_not_due', self::code($this->register([$bookingId])));
        $this->assertSame('validation_failed', self::code($this->register([])));
        $this->assertSame(1, DB::table('payouts')->count());
    }

    public function test_una_liquidacion_es_todo_o_nada_si_una_reserva_no_procede_ninguna_se_liquida(): void
    {
        $notReady = $this->paidBooking(self::localAt(32)); // sigue confirmada
        $ready = $this->completedBooking(self::localAt(30));
        $this->clock->set(MexicoTime::addHours($ready['endsAt'], 49));

        $result = $this->register([$ready['bookingId'], $notReady['bookingId']]);
        $this->assertSame('payout_not_due', self::code($result));
        $this->assertSame(['folio' => $notReady['folio']], $result->error()->details);
        $this->assertSame('completed', $this->bookingStatus($ready['bookingId']));
        $this->assertSame(0, DB::table('payouts')->count());
    }

    public function test_descuenta_del_pago_la_comision_de_pasarela_que_el_aliado_debe_por_haber_cancelado_otra_reserva(): void
    {
        $cancelled = $this->paidBooking(self::localAt(31));
        $another = $this->paidBooking(self::localAt(33));
        $done = $this->completedBooking(self::localAt(30));

        // La aliada cancela una reserva pagada: se le carga la comisión de la pasarela ($300).
        $this->cancelBooking($cancelled['bookingId'], $this->world->actors['ally']);
        $this->assertSame(30_000, ($this->service(RefundRepository::class)->findPending()[0] ?? null)?->allyCharge->cents);

        $this->clock->set(MexicoTime::addHours($done['endsAt'], 49));
        $first = $this->register([$done['bookingId']]);
        $this->assertSame(30_000, $first->value()->deductions->cents);
        $this->assertSame(639_600 - 30_000, $first->value()->net->cents);

        // El cargo ya se cobró: la siguiente liquidación no lo vuelve a descontar.
        $this->clock->set(MexicoTime::addMinutes($another['endsAt'], 1));
        $this->completeFinishedBookings();
        $this->clock->set(MexicoTime::addHours($another['endsAt'], 49));
        $second = $this->register([$another['bookingId']], reference: 'SPEI-000002');
        $this->assertTrue($second->value()->deductions->isZero());
        $this->assertSame(639_600, $second->value()->net->cents);
    }

    public function test_un_correo_caido_no_revierte_la_liquidacion(): void
    {
        ['bookingId' => $bookingId, 'endsAt' => $endsAt] = $this->completedBooking();
        $this->clock->set(MexicoTime::addHours($endsAt, 49));
        $this->accountNotifier->fail = true;

        $this->assertSame('ok', self::code($this->register([$bookingId])));
        $this->assertSame('settled', $this->bookingStatus($bookingId));
        $this->assertTrue($this->logger->has('error', 'payoutRegistered'));
    }
}
