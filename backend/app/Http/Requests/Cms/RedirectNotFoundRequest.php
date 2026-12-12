<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\RedirectNotFoundInput;

/** `POST /admin/seo/not-found/{id}/redirect`: `{ target, statusCode? }`. */
final class RedirectNotFoundRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'target' => ['nullable', 'string', 'max:500'],
            'statusCode' => ['nullable', 'integer', 'in:301,302,307,308,410,451'],
        ];
    }

    public function toInput(int $id): RedirectNotFoundInput
    {
        return new RedirectNotFoundInput($this->actor(), $id, $this->text('target') ?? '', $this->number('statusCode') ?? 301);
    }
}
