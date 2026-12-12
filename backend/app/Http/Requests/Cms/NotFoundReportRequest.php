<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\RecordNotFoundInput;

/** `POST /cms/not-found` (servicio): `{ path, locale?, referrer? }`. */
final class NotFoundReportRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:2000'],
            'locale' => ['nullable', 'string', 'in:es,en'],
            'referrer' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function toInput(): RecordNotFoundInput
    {
        return new RecordNotFoundInput((string) $this->text('path'), $this->localeOf(), $this->text('referrer'));
    }
}
