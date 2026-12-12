<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Ports\ClaimStatus;
use App\Application\Ports\Clock;
use App\Application\ReadModels\AdminReader;
use App\Application\ReadModels\Panels\AdminPanelReader;
use App\Domain\Ally\AllyStatus;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use DateTimeImmutable;

/**
 * `GET /panel/admin/queue`: lo que espera al equipo (solicitudes de alta, reclamaciones abiertas, pagos con anomalía, reembolsos
 * por ejecutar, liquidaciones que ya proceden y asistencias sin confirmar cerca del evento), con antigüedad y SLA
 * (`QueueKind::slaHours`). Reutiliza el lector del panel de administración. Solo el administrador.
 */
final readonly class GetWorkQueue
{
    public function __construct(
        private AdminReader $admin,
        private AdminPanelReader $panel,
        private Clock $clock,
        private BusinessRules $rules,
    ) {}

    /** @return Result<WorkQueue> */
    public function execute(AdminInput $input): Result
    {
        $allowed = $input->actor->requireAdmin();
        if ($allowed->isErr()) {
            return $allowed;
        }
        $now = $this->clock->now();

        $items = [];
        foreach ($this->admin->listApplications([AllyStatus::Pending]) as $application) {
            $items[] = $this->item($now, QueueKind::AllyApplication, $application->allyId, $application->displayName,
                $application->type->value, "{$application->applicantName} · {$application->applicantEmail}", null, $application->createdAt);
        }
        foreach ($this->admin->listClaims(ClaimStatus::Open) as $claim) {
            $items[] = $this->item($now, QueueKind::Claim, $claim->id, $claim->folio, $claim->type->value, $claim->description, null, $claim->createdAt);
        }
        foreach ($this->admin->listPaymentAnomalies() as $anomaly) {
            $items[] = $this->item($now, QueueKind::PaymentAnomaly, $anomaly->paymentId, $anomaly->folio, $anomaly->anomaly->value,
                $anomaly->dinerName, $anomaly->amount, $anomaly->createdAt);
        }
        foreach ($this->admin->listPendingRefunds() as $refund) {
            $items[] = $this->item($now, QueueKind::Refund, $refund->id, $refund->folio, $refund->reason, $refund->dinerName, $refund->amount, $refund->createdAt);
        }
        foreach ($this->admin->listDuePayouts($now, $this->rules->payoutDelayHours) as $group) {
            $oldest = null;
            foreach ($group->bookings as $booking) {
                $dueAt = MexicoTime::addHours($booking->endedAt, $this->rules->payoutDelayHours);
                $oldest = $oldest === null || $dueAt < $oldest ? $dueAt : $oldest;
            }
            $folios = implode(', ', array_map(static fn ($booking): string => $booking->folio, $group->bookings));
            $items[] = $this->item($now, QueueKind::Payout, $group->allyId, $group->allyName, $group->allyName, $folios,
                $group->gross->subtract($group->pendingCharges)->max(Money::zero()), $oldest ?? $now);
        }
        // Asistencia sin confirmar (A-04): desde `attendanceAlertHours` antes del inicio hasta que el aliado la confirma (o marca
        // «Voy en camino», que también la confirma) o el evento termina. Vence al empezar el evento.
        $alertHours = $this->rules->operations->attendanceAlertHours;
        foreach ($this->panel->unconfirmedAttendance(MexicoTime::addHours($now, $alertHours), $now) as $booking) {
            $items[] = $this->item($now, QueueKind::AttendanceUnconfirmed, $booking->bookingId, $booking->folio, $booking->allyName,
                "{$booking->allyEmail} · {$booking->allyPhone}", null, MexicoTime::addHours($booking->startsAt, -$alertHours), $booking->startsAt);
        }

        usort($items, static fn (QueueItem $a, QueueItem $b): int => [! $a->overdue, $a->since, $a->kind->value, $a->id]
            <=> [! $b->overdue, $b->since, $b->kind->value, $b->id]);

        $counts = array_fill_keys(array_map(static fn (QueueKind $kind): string => $kind->value, QueueKind::cases()), 0);
        foreach ($items as $item) {
            $counts[$item->kind->value]++;
        }

        return Result::ok(new WorkQueue($items, $counts));
    }

    private function item(
        DateTimeImmutable $now,
        QueueKind $kind,
        string $id,
        string $reference,
        string $title,
        ?string $detail,
        ?Money $amount,
        DateTimeImmutable $since,
        ?DateTimeImmutable $startsAt = null,
    ): QueueItem {
        $age = round(max(0.0, MexicoTime::hoursBetween($since, $now)), 1);
        $sla = $kind->slaHours($this->rules->operations);

        return new QueueItem($kind, $id, $reference, $title, $detail, $amount, $since, $age, $sla, $age >= $sla, $startsAt);
    }
}
