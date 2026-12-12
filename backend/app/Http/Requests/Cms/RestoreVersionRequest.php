<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\RestoreVersionInput;

/** `POST /admin/cms/pages/{id}/restore`: `{ versionNo }`. */
final class RestoreVersionRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['versionNo' => ['required', 'integer', 'min:1']];
    }

    public function toInput(string $pageId): RestoreVersionInput
    {
        return new RestoreVersionInput($this->actor(), $pageId, (int) $this->number('versionNo'));
    }
}
