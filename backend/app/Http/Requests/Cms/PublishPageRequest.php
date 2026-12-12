<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\PublishPageInput;

/** `POST /admin/cms/pages/{id}/publish`: `{ versionNo?, publishAt?, unpublishAt? }` (fechas ISO-8601). */
final class PublishPageRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'versionNo' => ['nullable', 'integer', 'min:1'],
            'publishAt' => ['nullable', 'date'],
            'unpublishAt' => ['nullable', 'date'],
        ];
    }

    public function toInput(string $pageId): PublishPageInput
    {
        return new PublishPageInput($this->actor(), $pageId, $this->number('versionNo'), $this->instant('publishAt'), $this->instant('unpublishAt'));
    }
}
