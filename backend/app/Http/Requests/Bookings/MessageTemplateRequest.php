<?php

declare(strict_types=1);

namespace App\Http\Requests\Bookings;

use App\Application\Actor;
use App\Application\UseCases\Bookings\SaveMessageTemplateInput;
use App\Domain\Booking\MessageTemplateDraft;
use App\Domain\Booking\RejectionCode;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Cuerpo de `POST /ally/message-templates` y `PUT /ally/message-templates/{id}` (A-02):
 * `{ name, reasonCode: RejectionCode | null, body: { es, en } }`. Aquí solo la forma; que haya texto en algún idioma y el tope
 * de plantillas los decide el caso de uso.
 */
final class MessageTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.MessageTemplateDraft::NAME_MAX],
            'reasonCode' => ['present', 'nullable', 'string', Rule::enum(RejectionCode::class)],
            'body' => ['required', 'array:es,en'],
            'body.es' => ['present', 'nullable', 'string', 'max:'.MessageTemplateDraft::BODY_MAX],
            'body.en' => ['present', 'nullable', 'string', 'max:'.MessageTemplateDraft::BODY_MAX],
        ];
    }

    public function toInput(Actor $actor, ?string $templateId): SaveMessageTemplateInput
    {
        $reason = $this->validated('reasonCode');

        return new SaveMessageTemplateInput(
            actor: $actor,
            templateId: $templateId,
            name: (string) $this->validated('name'),
            reasonCode: is_string($reason) ? RejectionCode::tryFrom($reason) : null,
            bodyEs: (string) ($this->validated('body.es') ?? ''),
            bodyEn: (string) ($this->validated('body.en') ?? ''),
        );
    }
}
