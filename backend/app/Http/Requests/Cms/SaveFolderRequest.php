<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Media\SaveMediaFolderInput;

/** `POST /admin/media/folders` (`{ name, parentId? }`) y `PATCH /admin/media/folders/{id}` (`{ name?, parentId? }`). */
final class SaveFolderRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:120'],
            'parentId' => ['sometimes', 'nullable', 'string', 'uuid'],
        ];
    }

    public function toInput(?string $id): SaveMediaFolderInput
    {
        return new SaveMediaFolderInput(
            actor: $this->actor(),
            id: $id,
            name: $this->text('name'),
            changeParent: $id === null || $this->sent('parentId'),
            parentId: $this->text('parentId'),
        );
    }
}
