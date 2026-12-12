<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\DuplicatePageInput;

/** `POST /admin/cms/pages/{id}/duplicate`: `{ path, locale? }`. */
final class DuplicatePageRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:255'],
            'locale' => ['nullable', 'string', 'in:es,en'],
        ];
    }

    public function toInput(string $pageId): DuplicatePageInput
    {
        return new DuplicatePageInput($this->actor(), $pageId, (string) $this->text('path'), $this->localeOf());
    }
}
