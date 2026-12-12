<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\SaveDraftInput;

/**
 * `PUT /admin/cms/pages/{id}/draft`: `{ content, baseVersionNo, autosave, note? }`. La forma del sobre (`content`) la valida a
 * fondo el dominio (`ContentValidator`); aquí solo que sea un objeto.
 */
final class SaveDraftRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'content' => ['present', 'array'],
            'baseVersionNo' => ['required', 'integer', 'min:0'],
            'autosave' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function toInput(string $pageId): SaveDraftInput
    {
        return new SaveDraftInput(
            actor: $this->actor(),
            pageId: $pageId,
            // Del cuerpo sin pasar por `validated()`: las reglas no deben recortar ni transformar el contenido.
            content: $this->input('content'),
            baseVersionNo: (int) $this->number('baseVersionNo'),
            autosave: $this->flag('autosave') === true,
            note: $this->text('note'),
        );
    }
}
