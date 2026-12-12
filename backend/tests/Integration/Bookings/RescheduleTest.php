<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\UseCases\Bookings\CancelBooking;
use App\Application\UseCases\Bookings\CancelBookingInput;
use App\Application\UseCases\Bookings\RescheduleBooking;
use App\Application\UseCases\Bookings\RescheduleBookingInput;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancellationReason;
use App\Domain\Booking\CancelledBy;
use App\Domain\Booking\OutcomeKind;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/** Reprogramación por fuerza mayor (porta `tests/integration/reschedule.test.ts`). */
final class RescheduleTest extends BookingTestCase
{
    /** @return Result<null> */
    private function reschedule(string $bookingId, DateTimeImmutable $newStartsAt, string $actor = 'diner'): Result
    {
        return $this->make(RescheduleBooking::class)->execute(
            new RescheduleBookingInput($bookingId, $this->world->actors[$actor], $newStartsAt),
        );
    }

    /** Reserva pagada a la que el administrador concedió reprogramar por fuerza mayor. */
    private function grantedBooking(): string
    {
        $created = $this->submitAcceptAndPay();
        $granted = $this->make(CancelBooking::class)->execute(new CancelBookingInput(
            $created->bookingId,
            $this->world->actors['admin'],
            CancellationReason::ForceMajeure,
            CancelledBy::Diner,
        ));
        $this->assertSame(OutcomeKind::Reschedule, $granted->value()->outcome->kind());

        return $created->bookingId;
    }

    public function test_el_comensal_elige_una_nueva_fecha_y_se_avisa_a_ambas_partes(): void
    {
        $bookingId = $this->grantedBooking();
        $newStart = $this->localAt(90);

        $this->assertSame('ok', self::code($this->reschedule($bookingId, $newStart)));

        $booking = $this->booking($bookingId);
        $this->assertSame(BookingStatus::Confirmed, $booking->status());
        $this->assertEquals($newStart, $booking->props->startsAt);
        $this->assertSame(180 * 60 * 1000, MexicoTime::toMillis($booking->props->endsAt) - MexicoTime::toMillis($newStart));
        $this->assertNull($booking->props->rescheduleUntil); // el permiso se usa una sola vez
        $this->assertContains('bookingRescheduled', $this->fakes->notifier->types());
    }

    public function test_sin_permiso_del_administrador_no_se_puede_reprogramar(): void
    {
        $created = $this->submitAcceptAndPay();

        $this->assertSame('invalid_transition', self::code($this->reschedule($created->bookingId, $this->localAt(60))));
    }

    public function test_solo_el_comensal_de_la_reserva_o_un_administrador(): void
    {
        $bookingId = $this->grantedBooking();

        foreach (['otherDiner', 'ally'] as $actor) {
            $this->assertSame('forbidden', self::code($this->reschedule($bookingId, $this->localAt(60), $actor)));
        }
    }

    public function test_respeta_el_plazo_de_6_meses_la_anticipacion_minima_y_el_horario_del_aliado(): void
    {
        $bookingId = $this->grantedBooking();

        $this->assertSame('lead_time_too_short', self::code($this->reschedule($bookingId, $this->localAt(250)))); // pasa de los 6 meses
        $this->assertSame('lead_time_too_short', self::code($this->reschedule($bookingId, $this->localAt(1)))); // menos de 48 h
        $this->assertSame('ally_unavailable', self::code($this->reschedule($bookingId, $this->localAt(60, '03:00')))); // fuera del horario
        $this->assertNotNull($this->booking($bookingId)->props->rescheduleUntil); // sigue pudiendo reprogramar
    }

    public function test_no_permite_empalmarse_con_otro_evento_del_aliado(): void
    {
        $bookingId = $this->grantedBooking();
        $this->submitAcceptAndPay(['dinerId' => $this->world->otherDinerId, 'startsAt' => $this->localAt(60)]);

        $this->assertSame('slot_taken', self::code($this->reschedule($bookingId, $this->localAt(60))));
    }

    public function test_una_reserva_inexistente_devuelve_not_found(): void
    {
        $this->assertSame('not_found', self::code($this->reschedule('00000000-0000-4000-8000-0000000000dd', $this->localAt(60))));
    }
}
