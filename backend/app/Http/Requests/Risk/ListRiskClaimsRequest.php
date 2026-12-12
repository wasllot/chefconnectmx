<?php

declare(strict_types=1);

namespace App\Http\Requests\Risk;

use App\Application\Ports\ClaimStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `GET /claims?status=open|resolved&bookingId=` (sin filtros, todas las que la persona puede ver). */
final class ListRiskClaimsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', Rule::enum(ClaimStatus::class)],
            'bookingId' => ['nullable', 'uuid'],
        ];
    }

    public function status(): ?ClaimStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? ClaimStatus::from($status) : null;
    }

    public function bookingId(): ?string
    {
        $id = $this->validated('bookingId');

        return is_string($id) ? strtolower($id) : null;
    }
}
