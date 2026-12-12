<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use App\Application\Actor;
use App\Application\UseCases\Claims\RespondToClaimInput;
use Illuminate\Foundation\Http\FormRequest;

/** `POST /claims/{id}/response` (aliado): `{ response }` en JSON o multipart con la evidencia como partes `evidence[]`. */
final class RespondToClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'response' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function hasInvalidUpload(): bool
    {
        return EvidenceFiles::hasInvalid($this);
    }

    public function toInput(Actor $actor, string $claimId): RespondToClaimInput
    {
        return new RespondToClaimInput($claimId, $actor, (string) $this->validated('response'), EvidenceFiles::of($this));
    }
}
