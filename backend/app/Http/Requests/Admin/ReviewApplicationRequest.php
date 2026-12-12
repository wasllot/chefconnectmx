<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Application\Actor;
use App\Application\UseCases\Moderation\ApplicationDecision;
use App\Application\UseCases\Moderation\ReviewAllyApplicationInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `POST /admin/applications/{allyId}/review`: `{ decision: 'approve' | 'reject', note: string | null }`. */
final class ReviewApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', Rule::enum(ApplicationDecision::class)],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function toInput(Actor $actor, string $allyId): ReviewAllyApplicationInput
    {
        $note = $this->validated('note');

        return new ReviewAllyApplicationInput(
            allyId: $allyId,
            actor: $actor,
            decision: ApplicationDecision::from((string) $this->validated('decision')),
            note: is_string($note) ? $note : null,
        );
    }
}
