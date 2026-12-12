<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\SaveBlockInput;
use App\Domain\Cms\BlockKind;

/** `POST /admin/cms/blocks` y `PUT /admin/cms/blocks/{id}`: `{ name, kind, content: [componentes], thumbnailMediaId? }`. */
final class SaveBlockRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['nullable', 'string', 'in:section,component'],
            'content' => ['present', 'array'],
            'thumbnailMediaId' => ['nullable', 'string', 'uuid'],
        ];
    }

    public function toInput(?string $id): SaveBlockInput
    {
        return new SaveBlockInput(
            actor: $this->actor(),
            id: $id,
            name: (string) $this->text('name'),
            kind: BlockKind::tryFrom((string) $this->text('kind')) ?? BlockKind::Section,
            content: $this->input('content'),
            thumbnailMediaId: $this->text('thumbnailMediaId'),
        );
    }
}
