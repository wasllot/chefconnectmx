<?php

declare(strict_types=1);

namespace Tests\Feature\Panels;

use App\Application\UseCases\Claims\OpenClaim;
use App\Application\UseCases\Claims\OpenClaimInput;
use App\Application\UseCases\Reviews\SubmitReview;
use App\Application\UseCases\Reviews\SubmitReviewInput;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;

/**
 * Escenario del administrador: una solicitud de alta pendiente (Thomas, creada "ahora"), tres reservas pagadas "ahora"
 * (6 invitados = $7,800 cada una): A (servicio el día +30) realizada y reseñada con 5 estrellas, B (día +31) cancelada por la
 * comensal con reembolso pendiente y C (día +32) realizada con una reclamación abierta. El reloj queda 49 horas después del
 * servicio de A (la liquidación de A ya procede; la de C está en pausa por la reclamación).
 */
abstract class AdminPanelTestCase extends PanelsApiTestCase
{
    /** Total de cada reserva del escenario (6 × $1,300) y su desglose. */
    protected const TOTAL = 780_000;

    protected const COMMISSION = 140_400;

    protected const ALLY_PAYOUT = 639_600;

    /**
     * @return array{allyId: string, a: array{bookingId: string, folio: string, endsAt: DateTimeImmutable}, b: array{bookingId: string, folio: string, endsAt: DateTimeImmutable}, c: array{bookingId: string, folio: string, endsAt: DateTimeImmutable}, claimId: string}
     */
    protected function seedPanel(): array
    {
        $allyId = $this->submitApplication();

        $a = $this->paidBooking(self::localAt(30));
        $b = $this->paidBooking(self::localAt(31));
        $c = $this->paidBooking(self::localAt(32));
        $this->cancelBooking($b['bookingId'], $this->world->actors['diner']);

        $this->clock->set(MexicoTime::addMinutes($a['endsAt'], 1));
        $this->completeFinishedBookings();
        $this->service(SubmitReview::class)->execute(new SubmitReviewInput($a['bookingId'], $this->world->actors['diner'], 5, 'Excelente'))->unwrap();

        $this->clock->set(MexicoTime::addMinutes($c['endsAt'], 10));
        $this->completeFinishedBookings();
        $claimId = $this->service(OpenClaim::class)->execute(new OpenClaimInput(
            $c['bookingId'],
            $this->world->actors['diner'],
            ClaimType::Noncompliance,
            'La cena terminó antes de lo acordado.',
            ['claims/foto-1.jpg'],
        ))->unwrap();

        $this->clock->set(MexicoTime::addHours($a['endsAt'], 49));

        return ['allyId' => $allyId, 'a' => $a, 'b' => $b, 'c' => $c, 'claimId' => $claimId];
    }
}
