<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\SuggestLinksInput;
use App\Domain\Shared\Locale;

/** `GET /admin/seo/links/suggest?q&locale&limit`. */
final class SuggestLinksRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'max:120'],
            'locale' => ['required', 'string', 'in:es,en'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:30'],
        ];
    }

    public function toInput(): SuggestLinksInput
    {
        return new SuggestLinksInput((string) $this->text('q'), $this->localeOf() ?? Locale::default(), $this->number('limit') ?? 15);
    }
}
