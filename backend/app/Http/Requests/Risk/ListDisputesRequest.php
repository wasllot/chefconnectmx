<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use App\Application\ReadModels\Risk\DisputeFilters;
use App\Domain\Risk\DisputeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `GET /admin/disputes?status=open,submitted&due=overdue|soon&q=&page=&perPage=`. */
final class ListDisputesRequest extends FormRequest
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
            'status' => ['nullable', 'string', self::listOf(array_map(static fn (DisputeStatus $s): string => $s->value, DisputeStatus::cases()))],
            'due' => ['nullable', 'string', Rule::in(['overdue', 'soon'])],
        ];
    }

    public function filters(): DisputeFilters
    {
        return new DisputeFilters(
            statuses: array_map(static fn (string $s): DisputeStatus => DisputeStatus::from($s), $this->list('status')),
            due: $this->text('due'),
        );
    }
}
