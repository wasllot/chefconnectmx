<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\UpdatePageInput;
use App\Domain\Cms\PageTemplate;

/** `PATCH /admin/cms/pages/{id}`: `{ path?, title?, template?, parentId? }` (`parentId: null` quita la página madre). */
final class UpdatePageRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'path' => ['sometimes', 'string', 'max:255'],
            'title' => ['sometimes', 'string', 'max:160'],
            'template' => ['sometimes', 'string', 'in:default,landing,legal,home'],
            'parentId' => ['sometimes', 'nullable', 'string', 'uuid'],
        ];
    }

    public function toInput(string $pageId): UpdatePageInput
    {
        return new UpdatePageInput(
            actor: $this->actor(),
            pageId: $pageId,
            path: $this->text('path'),
            title: $this->text('title'),
            template: PageTemplate::tryFrom((string) $this->text('template')),
            changeParent: $this->sent('parentId'),
            parentId: $this->text('parentId'),
        );
    }
}
