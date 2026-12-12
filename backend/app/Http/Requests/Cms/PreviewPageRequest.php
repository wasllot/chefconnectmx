<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\PreviewPageInput;

/** `GET /cms/pages/preview?token=…`. */
final class PreviewPageRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['token' => ['required', 'string', 'max:1000']];
    }

    public function toInput(): PreviewPageInput
    {
        return new PreviewPageInput((string) $this->text('token'));
    }
}
