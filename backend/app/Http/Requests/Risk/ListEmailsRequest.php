<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use App\Application\ReadModels\Risk\EmailDeliveryStatus;
use App\Application\ReadModels\Risk\EmailFilters;
use Illuminate\Foundation\Http\FormRequest;

/** `GET /admin/emails?status=pending,sent,failed&kind=&q=&page=&perPage=`. */
final class ListEmailsRequest extends FormRequest
{
    use PagedQuery;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            ...self::pageRules(),
            'status' => ['nullable', 'string', self::listOf(array_map(static fn (EmailDeliveryStatus $s): string => $s->value, EmailDeliveryStatus::cases()))],
            'kind' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function filters(): EmailFilters
    {
        return new EmailFilters(
            statuses: array_map(static fn (string $s): EmailDeliveryStatus => EmailDeliveryStatus::from($s), $this->list('status')),
            kind: $this->text('kind'),
        );
    }
}
