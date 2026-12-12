<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Domain\Shared\Locale;

/** Peticiones que solo llevan el idioma (`?locale=es` o `{ locale }`): globales y metadatos SEO. */
final class LocaleRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['locale' => ['required', 'string', 'in:es,en']];
    }

    public function locale(): Locale
    {
        return $this->localeOf() ?? Locale::default();
    }
}
