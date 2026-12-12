<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\ClaimPolicy;
use App\Domain\Booking\ClaimType;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\AssertsInstants;
use Tests\Unit\Domain\Support\DomainBuilders as B;

final class ClaimPolicyTest extends TestCase
{
    use AssertsInstants;

    private BusinessRules $rules;

    protected function setUp(): void
    {
        $this->rules = BusinessRules::defaults();
    }

    // ---- reclamaciones ----

    #[Test]
    public function el_incumplimiento_se_reclama_dentro_de_la_hora_siguiente_al_servicio(): void
    {
        $booking = B::aBooking(['status' => BookingStatus::Confirmed, 'startsAt' => B::hoursFromNow(-4)]); // terminó hace 1 h
        $endsAt = $booking->props->endsAt;

        $this->assertInstant(
            MexicoTime::addMilliseconds($endsAt, 3_600_000),
            ClaimPolicy::deadline(ClaimType::Noncompliance, $endsAt, $this->rules),
        );
        $this->assertTrue(
            ClaimPolicy::canOpen($booking, ClaimType::Noncompliance, MexicoTime::addMinutes($endsAt, 30), $this->rules)->isOk(),
        );
        $result = ClaimPolicy::canOpen($booking, ClaimType::Noncompliance, MexicoTime::addMinutes($endsAt, 61), $this->rules);
        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::ClaimWindowClosed, $result->error()->errorCode);
    }

    #[Test]
    public function salud_y_danos_se_reclaman_dentro_de_24_horas(): void
    {
        $booking = B::aBooking(['status' => BookingStatus::Confirmed, 'startsAt' => B::hoursFromNow(-4)]);
        $endsAt = $booking->props->endsAt;

        $this->assertTrue(ClaimPolicy::canOpen($booking, ClaimType::Health, MexicoTime::addHours($endsAt, 23), $this->rules)->isOk());
        $this->assertTrue(ClaimPolicy::canOpen($booking, ClaimType::Damage, MexicoTime::addHours($endsAt, 25), $this->rules)->isErr());
    }

    #[Test]
    public function no_se_puede_reclamar_antes_de_que_empiece_el_servicio_ni_una_reserva_sin_pago(): void
    {
        $future = B::aBooking(['status' => BookingStatus::Confirmed, 'startsAt' => B::daysFromNow(3)]);
        $this->assertTrue(ClaimPolicy::canOpen($future, ClaimType::Noncompliance, B::now(), $this->rules)->isErr());

        $unpaid = B::aBooking(['status' => BookingStatus::Accepted, 'startsAt' => B::hoursFromNow(-4)]);
        $this->assertTrue(ClaimPolicy::canOpen($unpaid, ClaimType::Noncompliance, B::now(), $this->rules)->isErr());
    }

    // ---- pago al aliado ----

    #[Test]
    public function corresponde_pagar_48_horas_despues_del_servicio(): void
    {
        $completed = B::aBooking(['status' => BookingStatus::Completed, 'startsAt' => B::hoursFromNow(-60)]); // terminó hace 57 h
        $justFinished = B::aBooking(['status' => BookingStatus::Completed, 'startsAt' => B::hoursFromNow(-6)]); // terminó hace 3 h

        $this->assertTrue(ClaimPolicy::isPayoutDue($completed, B::now(), false, $this->rules));
        $this->assertFalse(ClaimPolicy::isPayoutDue($justFinished, B::now(), false, $this->rules));
    }

    #[Test]
    public function una_reclamacion_abierta_retiene_el_pago(): void
    {
        $completed = B::aBooking(['status' => BookingStatus::Completed, 'startsAt' => B::hoursFromNow(-60)]);

        $this->assertFalse(ClaimPolicy::isPayoutDue($completed, B::now(), true, $this->rules));
    }

    #[Test]
    public function solo_se_paga_una_reserva_concluida(): void
    {
        $this->assertFalse(ClaimPolicy::isPayoutDue(
            B::aBooking(['status' => BookingStatus::Confirmed, 'startsAt' => B::hoursFromNow(-60)]),
            B::now(),
            false,
            $this->rules,
        ));
        $this->assertFalse(ClaimPolicy::isPayoutDue(
            B::aBooking(['status' => BookingStatus::Settled, 'startsAt' => B::hoursFromNow(-60)]),
            B::now(),
            false,
            $this->rules,
        ));
    }
}
