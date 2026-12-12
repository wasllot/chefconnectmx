<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\BookingView;
use App\Domain\Booking\RefundOutcome;

/**
 * Avisos por cada cambio de estado de la reserva (RF-18). Cada método avisa a quien corresponda
 * (comensal, aliado o ambos) en el idioma de cada destinatario. Los casos de uso los llaman con `BestEffort::run`,
 * así que pueden lanzar si el correo falla.
 */
interface BookingNotifier
{
    public function requestReceived(BookingView $view): void;

    public function requestAccepted(BookingView $view): void;

    /** @param  list<AllyListItem>  $alternatives  Aliados que se recomiendan en su lugar. */
    public function requestRejected(BookingView $view, array $alternatives): void;

    /** @param  list<AllyListItem>  $alternatives */
    public function requestExpired(BookingView $view, array $alternatives): void;

    public function paymentConfirmed(BookingView $view): void;

    /** @param  ?RefundOutcome  $refund  El reembolso calculado (`null` si se canceló sin pago). */
    public function bookingCancelled(BookingView $view, ?RefundOutcome $refund): void;

    /**
     * Recordatorio del tramo `$hoursBefore` (A-04) al comensal y al aliado. El del tramo `$attendanceTranche` le pide al aliado
     * confirmar su asistencia.
     */
    public function reminder(BookingView $view, int $hoursBefore, int $attendanceTranche): void;

    /** El aliado marcó «Voy en camino» (A-04): se avisa al comensal. */
    public function allyOnTheWay(BookingView $view): void;

    public function bookingRescheduled(BookingView $view): void;

    public function serviceCompleted(BookingView $view): void;
}
