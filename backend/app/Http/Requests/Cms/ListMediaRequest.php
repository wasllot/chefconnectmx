<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\Ports\Cms\MediaListFilter;

/** `GET /admin/media?q&folderId&type&sort&page&perPage` (`folderId=root` = sin carpeta). */
final class ListMediaRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'folderId' => ['nullable', 'string', 'max:36'],
            'type' => ['nullable', 'string', 'in:image,pdf'],
            'sort' => ['nullable', 'string', 'in:createdAt,-createdAt,name,-name,size,-size'],
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function filter(): MediaListFilter
    {
        return new MediaListFilter(
            q: $this->text('q'),
            folderId: $this->text('folderId'),
            type: $this->text('type'),
            sort: $this->text('sort') ?? '-createdAt',
            page: $this->pageNumber(),
            perPage: $this->perPage(40),
        );
    }
}
