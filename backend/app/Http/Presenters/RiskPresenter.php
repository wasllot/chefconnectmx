<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\ReadModels\Risk\BlocklistEntryView;
use App\Application\ReadModels\Risk\ClaimDetail;
use App\Application\ReadModels\Risk\ClaimEvidenceView;
use App\Application\ReadModels\Risk\DisputeRow;
use App\Application\ReadModels\Risk\EmailDeliveryDetail;
use App\Application\ReadModels\Risk\EmailDeliveryRow;
use App\Application\ReadModels\Risk\PayoutRiskView;
use App\Application\UseCases\Disputes\DisputeList;
use App\Application\UseCases\Support\EmailList;

/** JSON de dinero y riesgo (F5): reclamaciones completas, contracargos, estado de pagos, lista de bloqueo y bandeja de correos. */
final class RiskPresenter
{
    /** @return array<string, mixed> */
    public static function claim(ClaimDetail $claim): array
    {
        return [
            'id' => $claim->id,
            'bookingId' => $claim->bookingId,
            'folio' => $claim->folio,
            'type' => $claim->type->value,
            'status' => $claim->status->value,
            'description' => $claim->description,
            'openedByName' => $claim->openedByName,
            'allyId' => $claim->allyId,
            'allyName' => $claim->allyName,
            'createdAt' => Json::date($claim->createdAt),
            'allyResponseDeadline' => Json::date($claim->allyResponseDeadline),
            'allyResponse' => $claim->allyResponse,
            'allyRespondedAt' => Json::date($claim->allyRespondedAt),
            'evidence' => array_map(static fn (ClaimEvidenceView $e): array => [
                'id' => $e->id,
                'party' => $e->party->value,
                'fileName' => $e->fileName,
                'contentType' => $e->contentType,
                'sizeBytes' => $e->sizeBytes,
                'createdAt' => Json::date($e->createdAt),
            ], $claim->evidence),
            'resolution' => $claim->resolution,
            'outcome' => $claim->outcome?->value,
            'refundAmount' => Json::money($claim->refundAmount),
            'creditAmount' => Json::money($claim->creditAmount),
            'allyCharge' => Json::money($claim->allyCharge),
            'refundId' => $claim->refundId,
            'resolvedAt' => Json::date($claim->resolvedAt),
            'resolvedByName' => $claim->resolvedByName,
            'paidTotal' => Json::money($claim->paidTotal),
            'allyPayout' => Json::money($claim->allyPayout),
            'refundable' => Json::money($claim->refundable),
        ];
    }

    /** @return array<string, mixed> */
    public static function dispute(DisputeRow $dispute): array
    {
        return [
            'id' => $dispute->id,
            'bookingId' => $dispute->bookingId,
            'folio' => $dispute->folio,
            'allyId' => $dispute->allyId,
            'allyName' => $dispute->allyName,
            'dinerName' => $dispute->dinerName,
            'provider' => $dispute->provider,
            'providerDisputeId' => $dispute->providerDisputeId,
            'providerPaymentId' => $dispute->providerPaymentId,
            'status' => $dispute->status->value,
            'providerStatus' => $dispute->providerStatus,
            'amount' => Json::money($dispute->amount),
            'reason' => $dispute->reason,
            'openedAt' => Json::date($dispute->openedAt),
            'deadlineAt' => Json::date($dispute->deadlineAt),
            'submittedAt' => Json::date($dispute->submittedAt),
            'resolvedAt' => Json::date($dispute->resolvedAt),
            'resolution' => $dispute->resolution,
            'resolvedByName' => $dispute->resolvedByName,
            'allyPaid' => $dispute->allyPaid,
        ];
    }

    /** @return array<string, mixed> */
    public static function disputeList(DisputeList $list): array
    {
        return [
            'items' => array_values(array_map(self::dispute(...), $list->page->items)),
            'total' => $list->page->total,
            'page' => $list->page->page,
            'perPage' => $list->page->perPage,
            'summary' => [
                'active' => $list->summary->active,
                'overdue' => $list->summary->overdue,
                'dueSoon' => $list->summary->dueSoon,
                'activeAmount' => Json::money($list->summary->activeAmount),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function payoutRisk(PayoutRiskView $view): array
    {
        return [
            'allyId' => $view->allyId,
            'allyName' => $view->allyName,
            'status' => $view->risk->status->value,
            'reason' => $view->risk->reason?->value,
            'heldUntil' => Json::date($view->risk->heldUntil),
            'holdId' => $view->risk->holdId,
            'clabeLast4' => $view->clabeLast4,
            'changesInWindow' => $view->changesInWindow,
            'lastChangeAt' => Json::date($view->lastChangeAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function blocklistEntry(BlocklistEntryView $entry): array
    {
        return [
            'id' => $entry->id,
            'bankCode' => $entry->bankCode,
            'last4' => $entry->last4,
            'reason' => $entry->reason,
            'createdAt' => Json::date($entry->createdAt),
            'createdByName' => $entry->createdByName,
        ];
    }

    /** @return array<string, mixed> */
    public static function email(EmailDeliveryRow $row): array
    {
        return [
            'id' => $row->id,
            'kind' => $row->kind,
            'to' => $row->to,
            'subject' => $row->subject,
            'status' => $row->status->value,
            'attempts' => $row->attempts,
            'lastError' => $row->lastError,
            'nextAttemptAt' => Json::date($row->nextAttemptAt),
            'sentAt' => Json::date($row->sentAt),
            'createdAt' => Json::date($row->createdAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function emailDetail(EmailDeliveryDetail $detail): array
    {
        return [...self::email($detail->row), 'text' => $detail->text, 'html' => $detail->html];
    }

    /** @return array<string, mixed> */
    public static function emailList(EmailList $list): array
    {
        return [
            'items' => array_values(array_map(self::email(...), $list->page->items)),
            'total' => $list->page->total,
            'page' => $list->page->page,
            'perPage' => $list->page->perPage,
            'kinds' => $list->kinds,
            'counts' => (object) $list->counts,
        ];
    }
}
