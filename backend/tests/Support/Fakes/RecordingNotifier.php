<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Ports\BookingNotifier;
use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\BookingView;
use App\Domain\Booking\RefundOutcome;
use RuntimeException;

/** Registra los avisos de reserva enviados (equivale a `RecordingNotifier` del TS). Con `fail = true` simula el correo caído. */
final class RecordingNotifier implements BookingNotifier
{
    /** @var list<array{type: string, view: BookingView, alternatives: list<AllyListItem>, refund: ?RefundOutcome}> */
    public array $sent = [];

    public bool $fail = false;

    public function requestReceived(BookingView $view): void
    {
        $this->record('requestReceived', $view);
    }

    public function requestAccepted(BookingView $view): void
    {
        $this->record('requestAccepted', $view);
    }

    public function requestRejected(BookingView $view, array $alternatives): void
    {
        $this->record('requestRejected', $view, $alternatives);
    }

    public function requestExpired(BookingView $view, array $alternatives): void
    {
        $this->record('requestExpired', $view, $alternatives);
    }

    public function paymentConfirmed(BookingView $view): void
    {
        $this->record('paymentConfirmed', $view);
    }

    public function bookingCancelled(BookingView $view, ?RefundOutcome $refund): void
    {
        $this->record('bookingCancelled', $view, [], $refund);
    }

    /** @var list<array{hours: int, attendance: int, folio: string}> Tramos de los recordatorios enviados. */
    public array $reminders = [];

    public function reminder(BookingView $view, int $hoursBefore, int $attendanceTranche): void
    {
        $this->record('reminder', $view);
        $this->reminders[] = ['hours' => $hoursBefore, 'attendance' => $attendanceTranche, 'folio' => $view->booking->props->folio];
    }

    public function allyOnTheWay(BookingView $view): void
    {
        $this->record('allyOnTheWay', $view);
    }

    public function bookingRescheduled(BookingView $view): void
    {
        $this->record('bookingRescheduled', $view);
    }

    public function serviceCompleted(BookingView $view): void
    {
        $this->record('serviceCompleted', $view);
    }

    /** @return list<string> */
    public function types(): array
    {
        return array_map(static fn (array $n): string => $n['type'], $this->sent);
    }

    /** @param  list<AllyListItem>  $alternatives */
    private function record(string $type, BookingView $view, array $alternatives = [], ?RefundOutcome $refund = null): void
    {
        if ($this->fail) {
            throw new RuntimeException('correo caído');
        }
        $this->sent[] = ['type' => $type, 'view' => $view, 'alternatives' => $alternatives, 'refund' => $refund];
    }
}
