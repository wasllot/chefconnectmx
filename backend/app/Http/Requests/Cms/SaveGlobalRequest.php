<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\SaveGlobalInput;
use App\Domain\Cms\GlobalKey;
use App\Domain\Shared\Locale;

/** `PUT /admin/cms/globals/{key}`: `{ locale, content }` (`content` es el objeto del formulario estructurado). */
final class SaveGlobalRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', 'in:es,en'],
            'content' => ['present', 'array'],
        ];
    }

    public function toInput(GlobalKey $key): SaveGlobalInput
    {
        return new SaveGlobalInput($this->actor(), $key, $this->localeOf() ?? Locale::default(), $this->input('content'));
    }
}
