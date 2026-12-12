<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\IssuePreviewTokenInput;

/** `POST /admin/cms/pages/{id}/preview-token`: `{ ttlMinutes?, versionNo? }`. */
final class PreviewTokenRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'ttlMinutes' => ['nullable', 'integer', 'min:1', 'max:30'],
            'versionNo' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function toInput(string $pageId): IssuePreviewTokenInput
    {
        return new IssuePreviewTokenInput($this->actor(), $pageId, $this->number('ttlMinutes'), $this->number('versionNo'));
    }
}
