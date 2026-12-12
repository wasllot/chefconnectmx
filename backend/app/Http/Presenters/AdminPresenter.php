<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\ReadModels\AdminCounts;
use App\Application\ReadModels\AllyAdminRow;
use App\Application\ReadModels\AllyApplicationDocumentView;
use App\Application\ReadModels\AllyApplicationView;
use App\Application\ReadModels\ClaimView;
use App\Application\ReadModels\DuePayoutBooking;
use App\Application\ReadModels\DuePayoutGroup;
use App\Application\ReadModels\PaymentAnomalyView;
use App\Application\ReadModels\PayoutRow;
use App\Application\ReadModels\RefundView;
use App\Application\ReadModels\ReviewRow;
use App\Application\UseCases\Moderation\RecordedWarning;
use App\Application\UseCases\Money\RegisterPayoutOutput;

/**
 * JSON del panel de administración: las mismas claves (camelCase) que los tipos de `src/application/read-models/admin.ts`, fechas
 * ISO‑8601 UTC con milisegundos y dinero en centavos enteros. Ninguna clave se omite: lo que no tiene valor va como `null`.
 */
final class AdminPresenter
{
    /** @return array{pendingApplications: int, pendingRefunds: int, openClaims: int, paymentAnomalies: int, duePayoutBookings: int} */
    public static function counts(AdminCounts $counts): array
    {
        return [
            'pendingApplications' => $counts->pendingApplications,
            'pendingRefunds' => $counts->pendingRefunds,
            'openClaims' => $counts->openClaims,
            'paymentAnomalies' => $counts->paymentAnomalies,
            'duePayoutBookings' => $counts->duePayoutBookings,
        ];
    }

    /** @return array<string, mixed> */
    public static function application(AllyApplicationView $view): array
    {
        return [
            'allyId' => $view->allyId,
            'displayName' => $view->displayName,
            'type' => $view->type->value,
            'status' => $view->status->value,
            'experienceYears' => $view->experienceYears,
            'languages' => array_values($view->languages),
            'applicantName' => $view->applicantName,
            'applicantEmail' => $view->applicantEmail,
            'applicantPhone' => $view->applicantPhone,
            'curp' => $view->curp,
            'rfc' => $view->rfc,
            'reviewNote' => $view->reviewNote,
            'createdAt' => Json::date($view->createdAt),
            'documents' => array_map(static fn (AllyApplicationDocumentView $document): array => [
                'id' => $document->id,
                'type' => $document->type->value,
                'fileName' => $document->fileName,
            ], array_values($view->documents)),
        ];
    }

    /** @return array<string, mixed> */
    public static function ally(AllyAdminRow $row): array
    {
        return [
            'allyId' => $row->allyId,
            'displayName' => $row->displayName,
            'slug' => $row->slug,
            'type' => $row->type->value,
            'status' => $row->status->value,
            'published' => $row->published,
            'email' => $row->email,
            'warnings' => $row->warnings,
        ];
    }

    /** @return array<string, mixed> */
    public static function refund(RefundView $refund): array
    {
        return [
            'id' => $refund->id,
            'bookingId' => $refund->bookingId,
            'folio' => $refund->folio,
            'dinerName' => $refund->dinerName,
            'amount' => Json::money($refund->amount),
            'allyCharge' => Json::money($refund->allyCharge),
            'reason' => $refund->reason,
            'createdAt' => Json::date($refund->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function paymentAnomaly(PaymentAnomalyView $anomaly): array
    {
        return [
            'paymentId' => $anomaly->paymentId,
            'bookingId' => $anomaly->bookingId,
            'folio' => $anomaly->folio,
            'anomaly' => $anomaly->anomaly->value,
            'providerPaymentId' => $anomaly->providerPaymentId,
            'amount' => Json::money($anomaly->amount),
            'bookingTotal' => Json::money($anomaly->bookingTotal),
            'dinerName' => $anomaly->dinerName,
            'createdAt' => Json::date($anomaly->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function claim(ClaimView $claim): array
    {
        return [
            'id' => $claim->id,
            'bookingId' => $claim->bookingId,
            'folio' => $claim->folio,
            'type' => $claim->type->value,
            'description' => $claim->description,
            'status' => $claim->status->value,
            'resolution' => $claim->resolution,
            'openedByName' => $claim->openedByName,
            'allyName' => $claim->allyName,
            'evidencePaths' => array_values($claim->evidencePaths),
            'createdAt' => Json::date($claim->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function duePayout(DuePayoutGroup $group): array
    {
        return [
            'allyId' => $group->allyId,
            'allyName' => $group->allyName,
            'clabe' => $group->clabe,
            'gross' => Json::money($group->gross),
            'pendingCharges' => Json::money($group->pendingCharges),
            'bookings' => array_map(static fn (DuePayoutBooking $booking): array => [
                'bookingId' => $booking->bookingId,
                'folio' => $booking->folio,
                'endedAt' => Json::date($booking->endedAt),
                'allyPayout' => Json::money($booking->allyPayout),
            ], array_values($group->bookings)),
        ];
    }

    /** @return array<string, mixed> */
    public static function payout(PayoutRow $payout): array
    {
        return [
            'id' => $payout->id,
            'allyName' => $payout->allyName,
            'amount' => Json::money($payout->amount),
            'paidAt' => Json::date($payout->paidAt),
            'transferReference' => $payout->transferReference,
            'folios' => array_values($payout->folios),
        ];
    }

    /** @return array<string, mixed> */
    public static function review(ReviewRow $review): array
    {
        return [
            'id' => $review->id,
            'allyName' => $review->allyName,
            'reviewerName' => $review->reviewerName,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'visible' => $review->visible,
            'createdAt' => Json::date($review->createdAt),
        ];
    }

    /**
     * `RegisterPayoutOutput` con el dinero en centavos.
     *
     * @return array{payoutId: string, gross: int, deductions: int, net: int}
     */
    public static function registeredPayout(RegisterPayoutOutput $output): array
    {
        return [
            'payoutId' => $output->payoutId,
            'gross' => $output->gross->cents,
            'deductions' => $output->deductions->cents,
            'net' => $output->net->cents,
        ];
    }

    /**
     * Resultado de un aviso por contratación externa (acuerdo 4: al menos `removed`).
     *
     * @return array{warnings: int, removed: bool}
     */
    public static function recordedWarning(RecordedWarning $warning): array
    {
        return ['warnings' => $warning->warnings, 'removed' => $warning->removed];
    }

    /**
     * Presenta cada elemento de una lista con `$present` (una lista vacía es `[]`).
     *
     * @template T
     *
     * @param  list<T>  $items
     * @param  callable(T): array<string, mixed>  $present
     * @return list<array<string, mixed>>
     */
    public static function list(array $items, callable $present): array
    {
        return array_values(array_map($present, $items));
    }
}
