<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\SaveTemplateInput;

/** `POST /admin/cms/templates` y `PUT /admin/cms/templates/{id}`: `{ name, description?, locale?, content, thumbnailMediaId? }`. */
final class SaveTemplateRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'locale' => ['nullable', 'string', 'in:es,en'],
            'content' => ['present', 'array'],
            'thumbnailMediaId' => ['nullable', 'string', 'uuid'],
        ];
    }

    public function toInput(?string $id): SaveTemplateInput
    {
        return new SaveTemplateInput(
            actor: $this->actor(),
            id: $id,
            name: (string) $this->text('name'),
            description: $this->text('description') ?? '',
            locale: $this->localeOf(),
            content: $this->input('content'),
            thumbnailMediaId: $this->text('thumbnailMediaId'),
        );
    }
}
