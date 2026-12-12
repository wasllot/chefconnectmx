<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\Ports\RefundRecord;
use App\Application\Ports\RefundRepository;
use App\Application\Ports\RefundStatus;
use App\Application\UseCases\Bookings\CancelBooking;
use App\Application\UseCases\Bookings\CancelBookingInput;
use App\Application\UseCases\Bookings\CancelBookingOutput;
use App\Application\UseCases\Bookings\ExecuteRefund;
use App\Application\UseCases\Bookings\ExecuteRefundInput;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;
use App\Domain\Booking\OutcomeKind;
use App\Domain\Booking\RefundTier;
use App\Domain\Booking\RescheduleOutcome;
use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\Result;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Cancelación y reembolsos (porta `tests/integration/cancellation-and-refunds.test.ts`). La pasarela cobra $300 de comisión
 * sobre un pago de $7,800 (6 comensales × $1,300).
 */
final class CancellationAndRefundsTest extends BookingTestCase
{
    /** @return Result<CancelBookingOutput> */
    private function cancel(string $bookingId, string $actor, CancellationReason $reason = CancellationReason::Standard, ?CancelledBy $onBehalfOf = null): Result
    {
        return $this->make(CancelBooking::class)->execute(
            new CancelBookingInput($bookingId, $this->world->actors[$actor], $reason, $onBehalfOf),
        );
    }

    /** @return Result<null> */
    private function executeRefund(string $refundId, string $actor = 'admin'): Result
    {
        return $this->make(ExecuteRefund::class)->execute(new ExecuteRefundInput($refundId, $this->world->actors[$actor]));
    }

    private function refund(string $refundId): ?RefundRecord
    {
        return $this->make(RefundRepository::class)->findById($refundId);
    }

    // ---- cancelación por el comensal -------------------------------------------------------------

    public function test_con_mas_de_20_dias_reembolso_total_menos_la_comision_de_la_pasarela(): void
    {
        $created = $this->submitAcceptAndPay();

        $result = $this->cancel($created->bookingId, 'diner');

        $this->assertTrue($result->isOk());
        $this->assertSame(BookingStatus::Cancelled, $result->value()->status);
        $this->assertSame(OutcomeKind::Refund, $result->value()->outcome->kind());
        $refund = $this->pendingRefunds()[0] ?? $this->fail('Debía quedar un reembolso pendiente');
        $this->assertSame(750_000, $refund->amount->cents); // $7,800 − $300
        $this->assertNotNull($refund->paymentId);
        $this->assertContains('bookingCancelled', $this->fakes->notifier->types());
    }

    public function test_de_8_a_20_dias_50_menos_la_comision_el_aliado_recibe_lo_retenido_menos_el_18(): void
    {
        $created = $this->submitAcceptAndPay(['startsAt' => $this->localAt(10)]);

        $this->cancel($created->bookingId, 'diner');

        $refund = $this->pendingRefunds()[0] ?? $this->fail('Debía quedar un reembolso pendiente');
        $this->assertSame(360_000, $refund->amount->cents); // $3,900 − $300
        $cancellation = $this->booking($created->bookingId)->props->cancellation ?? $this->fail('Faltó el desglose');
        $this->assertSame(RefundTier::Partial, $cancellation->tier);
        $this->assertSame(GatewayFeeBearer::Diner, $cancellation->gatewayFeeBearer);
        $this->assertSame(390_000, $cancellation->retained->cents);
        $this->assertSame(70_200, $cancellation->commission->cents); // 18% de $3,900
        $this->assertSame(319_800, $cancellation->allyPayout->cents);
    }

    public function test_con_7_dias_o_menos_sin_reembolso_la_reserva_queda_cancelada(): void
    {
        $created = $this->submitAcceptAndPay(['startsAt' => $this->localAt(5)]);

        $result = $this->cancel($created->bookingId, 'diner');

        $this->assertTrue($result->isOk());
        $this->assertSame([], $this->pendingRefunds());
        $booking = $this->booking($created->bookingId);
        $this->assertSame(BookingStatus::Cancelled, $booking->status());
        $cancellation = $booking->props->cancellation ?? $this->fail('Faltó el desglose');
        $this->assertSame(RefundTier::None, $cancellation->tier);
        $this->assertSame(GatewayFeeBearer::Platform, $cancellation->gatewayFeeBearer);
        $this->assertSame(639_600, $cancellation->allyPayout->cents); // el aliado cobra lo retenido − 18%
    }

    public function test_antes_de_pagar_solo_cierra_la_solicitud_sin_mover_dinero(): void
    {
        $created = $this->submitAndAccept();

        $result = $this->cancel($created->bookingId, 'diner');

        $this->assertSame(OutcomeKind::NoCharge, $result->value()->outcome->kind());
        $this->assertSame([], $this->pendingRefunds());
        $this->assertSame(BookingStatus::Cancelled, $this->booking($created->bookingId)->status());
    }

    // ---- cancelación por el aliado ---------------------------------------------------------------

    public function test_devuelve_el_100_al_comensal_y_le_carga_la_comision_de_la_pasarela_al_aliado(): void
    {
        $created = $this->submitAcceptAndPay(['startsAt' => $this->localAt(3)]);

        $this->cancel($created->bookingId, 'ally');

        $refund = $this->pendingRefunds()[0] ?? $this->fail('Debía quedar un reembolso pendiente');
        $this->assertSame(780_000, $refund->amount->cents);
        $this->assertSame(30_000, $refund->allyCharge->cents);
        $booking = $this->booking($created->bookingId);
        $this->assertSame(CancelledBy::Ally, $booking->props->cancelledBy);
        $this->assertTrue($booking->props->cancellation?->offerAlternativeAlly);
    }

    // ---- autorización ----------------------------------------------------------------------------

    public function test_un_tercero_no_puede_cancelar_la_reserva(): void
    {
        $created = $this->submitAcceptAndPay();

        foreach (['otherDiner', 'otherAlly'] as $actor) {
            $this->assertSame('forbidden', self::code($this->cancel($created->bookingId, $actor)));
        }
        $this->assertSame(BookingStatus::Confirmed, $this->booking($created->bookingId)->status());
    }

    public function test_el_administrador_debe_indicar_en_nombre_de_quien_cancela_y_queda_en_la_bitacora(): void
    {
        $created = $this->submitAcceptAndPay();

        $missing = $this->cancel($created->bookingId, 'admin');
        $this->assertTrue($missing->isErr());

        $result = $this->cancel($created->bookingId, 'admin', CancellationReason::Standard, CancelledBy::Ally);
        $this->assertTrue($result->isOk());
        $audit = DB::table('audit_log')->where('action', 'booking.cancel')->get();
        $this->assertCount(1, $audit);
        $this->assertSame($this->world->adminId, $audit[0]->actor_id);
    }

    // ---- fuerza mayor ----------------------------------------------------------------------------

    public function test_solo_el_administrador_puede_declararla(): void
    {
        $created = $this->submitAcceptAndPay();

        $result = $this->cancel($created->bookingId, 'diner', CancellationReason::ForceMajeure);

        $this->assertSame('forbidden', self::code($result));
    }

    public function test_no_hay_reembolso_la_reserva_sigue_confirmada_y_se_concede_reprogramar_6_meses(): void
    {
        $created = $this->submitAcceptAndPay();

        $result = $this->cancel($created->bookingId, 'admin', CancellationReason::ForceMajeure, CancelledBy::Diner);

        $this->assertInstanceOf(RescheduleOutcome::class, $result->value()->outcome);
        $booking = $this->booking($created->bookingId);
        $this->assertSame(BookingStatus::Confirmed, $booking->status());
        $this->assertEquals(new DateTimeImmutable('2027-07-10T18:00:00.000Z'), $booking->props->rescheduleUntil);
        $this->assertSame([], $this->pendingRefunds());
    }

    // ---- ejecución del reembolso -----------------------------------------------------------------

    /** @return array{string, RefundRecord} id de la reserva y su reembolso pendiente */
    private function cancelledWithRefund(): array
    {
        $created = $this->submitAcceptAndPay();
        $this->cancel($created->bookingId, 'diner');

        return [$created->bookingId, $this->pendingRefunds()[0] ?? $this->fail('Debía quedar un reembolso pendiente')];
    }

    public function test_el_administrador_ejecuta_el_reembolso_en_la_pasarela_y_la_reserva_queda_reembolsada(): void
    {
        [$bookingId, $refund] = $this->cancelledWithRefund();

        $result = $this->executeRefund($refund->id);

        $this->assertTrue($result->isOk());
        $this->assertCount(1, $this->fakes->gateway->refunds);
        $this->assertSame("refund-{$refund->id}", $this->fakes->gateway->refunds[0]['idempotencyKey']);
        $this->assertSame(750_000, $this->fakes->gateway->refunds[0]['amount']->cents);
        $this->assertSame(BookingStatus::Refunded, $this->booking($bookingId)->status());
        $this->assertSame(RefundStatus::Executed, $this->refund($refund->id)?->status);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'refund.execute')->count());
    }

    public function test_solo_el_administrador_puede_ejecutarlo(): void
    {
        [, $refund] = $this->cancelledWithRefund();

        foreach (['diner', 'ally'] as $actor) {
            $this->assertSame('forbidden', self::code($this->executeRefund($refund->id, $actor)));
        }
        $this->assertSame([], $this->fakes->gateway->refunds);
    }

    public function test_no_se_reembolsa_dos_veces(): void
    {
        [, $refund] = $this->cancelledWithRefund();
        $this->executeRefund($refund->id);

        $again = $this->executeRefund($refund->id);

        $this->assertSame('refund_not_applicable', self::code($again));
        $this->assertCount(1, $this->fakes->gateway->refunds);
    }

    public function test_si_la_pasarela_falla_el_reembolso_sigue_pendiente_y_se_puede_reintentar(): void
    {
        [$bookingId, $refund] = $this->cancelledWithRefund();
        $this->fakes->gateway->failRefund = true;

        $failed = $this->executeRefund($refund->id);

        $this->assertSame('payment_gateway_failure', self::code($failed));
        $this->assertSame(RefundStatus::Pending, $this->refund($refund->id)?->status);
        $this->assertSame(BookingStatus::Cancelled, $this->booking($bookingId)->status());

        $this->fakes->gateway->failRefund = false;
        $retry = $this->executeRefund($refund->id);
        $this->assertTrue($retry->isOk());
        $this->assertSame(BookingStatus::Refunded, $this->booking($bookingId)->status());
    }

    public function test_un_reembolso_inexistente_devuelve_not_found(): void
    {
        $this->assertSame('not_found', self::code($this->executeRefund('00000000-0000-4000-8000-0000000000aa')));
    }

    // ---- reservas inexistentes -------------------------------------------------------------------

    public function test_cancelar_devuelve_not_found(): void
    {
        $result = $this->cancel('00000000-0000-4000-8000-0000000000bb', 'admin', CancellationReason::Standard, CancelledBy::Diner);

        $this->assertTrue($result->isErr());
        $this->assertSame('not_found', self::code($result));
    }
}
