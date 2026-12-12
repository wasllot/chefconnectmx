<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

/** `GET /cms/pages/index?locale=` (opcional) y `GET /admin/cms/templates?locale=` (opcional). */
final class PagesIndexRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['locale' => ['nullable', 'string', 'in:es,en']];
    }
}
