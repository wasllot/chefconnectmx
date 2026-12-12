<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** `{ visible: boolean }`: mostrar u ocultar un perfil (`/admin/allies/{id}/visibility`) o una reseña (`/admin/reviews/{id}/moderate`). */
final class VisibilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'visible' => ['required', 'boolean'],
        ];
    }

    public function visible(): bool
    {
        return $this->boolean('visible');
    }
}
