<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\ImportRedirectsInput;
use Illuminate\Http\UploadedFile;

/** `POST /admin/redirects/import` (multipart): la parte `file` con el CSV (hasta 2 MB). */
final class ImportRedirectsRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['file' => ['required', 'file', 'max:2048']];
    }

    public function toInput(): ImportRedirectsInput
    {
        $file = $this->file('file');

        return new ImportRedirectsInput($this->actor(), $file instanceof UploadedFile ? (string) $file->get() : '');
    }
}
