<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\CheckKeyphraseInput;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/** `GET /admin/seo/keyphrase/check?keyphrase&locale&excludeEntityType&excludeEntityId`. */
final class KeyphraseCheckRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'keyphrase' => ['required', 'string', 'max:100'],
            'locale' => ['required', 'string', 'in:es,en'],
            'excludeEntityType' => ['nullable', 'string', 'in:page,ally,zone,occasion,listing'],
            'excludeEntityId' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function toInput(): CheckKeyphraseInput
    {
        return new CheckKeyphraseInput(
            (string) $this->text('keyphrase'),
            $this->localeOf() ?? Locale::default(),
            SeoEntityType::tryFrom((string) $this->text('excludeEntityType')),
            $this->text('excludeEntityId'),
        );
    }
}
