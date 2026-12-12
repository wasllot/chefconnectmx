<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Booking\ClaimType;
use App\Domain\Shared\Money;

/**
 * Avisos que no son de una reserva: solicitudes de aliados, moderación, liquidaciones y reclamaciones.
 * Los casos de uso los llaman con `BestEffort::run`, así que pueden lanzar si el correo falla.
 */
interface AccountNotifier
{
    /** Avisa al equipo que llegó una solicitud de alta. */
    public function allyApplicationReceived(string $allyName, string $applicantEmail): void;

    public function allyApplicationReviewed(Recipient $to, bool $approved, ?string $note): void;

    /** Aviso por contratación externa; `$removed` indica si fue la baja definitiva. */
    public function allyWarned(Recipient $to, bool $removed, string $reason): void;

    public function payoutRegistered(Recipient $to, Money $amount, string $reference, int $bookingCount): void;

    public function claimOpened(string $folio, ClaimType $type, string $description, Recipient $diner, Recipient $ally): void;

    public function claimResolved(string $folio, string $resolution, Recipient $diner, Recipient $ally): void;
}
