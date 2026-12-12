<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use App\Application\Ports\ClaimStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `GET /admin/claims?status=open|resolved` (sin `status`, las abiertas). */
final class ListClaimsRequest extends FormRequest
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
        ];
    }

    public function status(): ClaimStatus
    {
        $status = $this->validated('status');

        return is_string($status) ? ClaimStatus::from($status) : ClaimStatus::Open;
    }
}
