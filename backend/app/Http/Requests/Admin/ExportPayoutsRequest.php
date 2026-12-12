<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** `GET /admin/payouts/export?kind=due|paid`: pendientes (con CLABE) o ya registradas (por omisión, `paid`, como el TS). */
final class ExportPayoutsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'kind' => ['nullable', 'string', 'in:due,paid'],
        ];
    }

    /** @return 'due'|'paid' */
    public function kind(): string
    {
        return $this->validated('kind') === 'due' ? 'due' : 'paid';
    }
}
