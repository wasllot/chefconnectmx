<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\ResolveEntitySeoInput;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/** `GET /seo/resolve?entityType=ally|zone|occasion|listing&slug=&locale=&allyType=`. */
final class SeoResolveRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'entityType' => ['required', 'string', 'in:ally,zone,occasion,listing'],
            'slug' => ['required', 'string', 'max:120'],
            'locale' => ['required', 'string', 'in:es,en'],
            'allyType' => ['nullable', 'string', 'max:20'],
        ];
    }

    public function toInput(): ResolveEntitySeoInput
    {
        return new ResolveEntitySeoInput(
            SeoEntityType::from((string) $this->text('entityType')),
            (string) $this->text('slug'),
            $this->localeOf() ?? Locale::default(),
            $this->text('allyType'),
        );
    }
}
