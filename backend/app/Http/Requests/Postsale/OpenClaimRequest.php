<?php

declare(strict_types=1);

namespace App\Http\Requests\Postsale;

use App\Application\Actor;
use App\Application\UseCases\Claims\OpenClaimInput;
use App\Domain\Booking\ClaimType;
use App\Http\Requests\Risk\EvidenceFiles;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /bookings/{folio}/claims`: `{ type, description, evidencePaths? }` en JSON o, con evidencia (M-03), multipart con las
 * mismas claves y los archivos como partes `evidence[]`. Que la descripción sea suficiente, la ventana siga abierta y los archivos
 * sean fotos o PDF válidos (cantidad y tamaño) lo decide el caso de uso.
 */
final class OpenClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', Rule::enum(ClaimType::class)],
            'description' => ['nullable', 'string', 'max:5000'],
            'evidencePaths' => ['nullable', 'array', 'max:10'],
            'evidencePaths.*' => ['required', 'string', 'max:300'],
        ];
    }

    /** ¿Llegó alguna parte de evidencia rota? Se responde `upload_invalid`. */
    public function hasInvalidUpload(): bool
    {
        return EvidenceFiles::hasInvalid($this);
    }

    public function toInput(Actor $actor, string $bookingId): OpenClaimInput
    {
        return new OpenClaimInput(
            bookingId: $bookingId,
            actor: $actor,
            type: ClaimType::from((string) $this->validated('type')),
            description: (string) $this->validated('description'),
            evidencePaths: array_values(array_map('strval', (array) $this->validated('evidencePaths', []))),
            files: EvidenceFiles::of($this),
        );
    }
}
