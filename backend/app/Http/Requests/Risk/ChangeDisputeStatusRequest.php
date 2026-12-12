<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use App\Application\Actor;
use App\Application\UseCases\Disputes\ChangeDisputeStatusInput;
use App\Domain\Risk\DisputeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `POST /admin/disputes/{id}/status`: `{ status: 'submitted' | 'won' | 'lost', note? }` (la nota es obligatoria al resolver). */
final class ChangeDisputeStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in([DisputeStatus::Submitted->value, DisputeStatus::Won->value, DisputeStatus::Lost->value])],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function toInput(Actor $actor, string $disputeId): ChangeDisputeStatusInput
    {
        return new ChangeDisputeStatusInput($disputeId, $actor, DisputeStatus::from((string) $this->validated('status')), (string) $this->validated('note'));
    }
}
