<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\ResolvePageInput;
use App\Domain\Shared\Locale;

/** `GET /cms/pages/resolve?locale=es&path=/nosotros`. */
final class ResolvePageRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', 'in:es,en'],
            'path' => ['required', 'string', 'max:500'],
        ];
    }

    public function toInput(): ResolvePageInput
    {
        return new ResolvePageInput($this->localeOf() ?? Locale::default(), (string) $this->text('path'));
    }
}
