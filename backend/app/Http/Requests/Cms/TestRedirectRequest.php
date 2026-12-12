<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\TestRedirectInput;

/** `POST /admin/redirects/test`: `{ path, locale? }`. */
final class TestRedirectRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:500'],
            'locale' => ['nullable', 'string', 'in:es,en'],
        ];
    }

    public function toInput(): TestRedirectInput
    {
        return new TestRedirectInput((string) $this->text('path'), $this->localeOf());
    }
}
