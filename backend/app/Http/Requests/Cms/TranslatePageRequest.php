<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\TranslatePageInput;
use App\Domain\Shared\Locale;

/** `POST /admin/cms/pages/{id}/translate`: `{ targetLocale }`. */
final class TranslatePageRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['targetLocale' => ['required', 'string', 'in:es,en']];
    }

    public function toInput(string $pageId): TranslatePageInput
    {
        return new TranslatePageInput($this->actor(), $pageId, $this->localeOf('targetLocale') ?? Locale::En);
    }
}
