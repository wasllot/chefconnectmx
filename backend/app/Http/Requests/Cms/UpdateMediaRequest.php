<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Media\UpdateMediaInput;
use App\Domain\Shared\LocalizedText;

/** `PATCH /admin/media/{id}`: `{ alt?: {es,en}, title?: {es,en}, caption?: {es,en}, folderId?, focalX?, focalY? }`. */
final class UpdateMediaRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $rules = [
            'folderId' => ['sometimes', 'nullable', 'string', 'uuid'],
            'focalX' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'focalY' => ['sometimes', 'integer', 'min:0', 'max:100'],
        ];
        foreach (['alt' => 300, 'title' => 200, 'caption' => 1000] as $field => $max) {
            $rules[$field] = ['sometimes', 'array'];
            $rules["{$field}.es"] = ['nullable', 'string', "max:{$max}"];
            $rules["{$field}.en"] = ['nullable', 'string', "max:{$max}"];
        }

        return $rules;
    }

    public function toInput(string $id): UpdateMediaInput
    {
        return new UpdateMediaInput(
            actor: $this->actor(),
            id: $id,
            alt: $this->localized('alt'),
            title: $this->localized('title'),
            caption: $this->localized('caption'),
            changeFolder: $this->sent('folderId'),
            folderId: $this->text('folderId'),
            focalX: $this->number('focalX'),
            focalY: $this->number('focalY'),
        );
    }

    private function localized(string $field): ?LocalizedText
    {
        if (! $this->sent($field)) {
            return null;
        }

        return new LocalizedText((string) ($this->text("{$field}.es") ?? ''), (string) ($this->text("{$field}.en") ?? ''));
    }
}
