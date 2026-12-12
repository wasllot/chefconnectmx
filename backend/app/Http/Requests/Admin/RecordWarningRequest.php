<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Application\Actor;
use App\Application\UseCases\Moderation\RecordExternalContractingWarningInput;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /admin/allies/{allyId}/warnings`: `{ reason }` (el caso de uso exige que describa lo ocurrido). */
final class RecordWarningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function toInput(Actor $actor, string $allyId): RecordExternalContractingWarningInput
    {
        return new RecordExternalContractingWarningInput($allyId, $actor, (string) $this->validated('reason'));
    }
}
