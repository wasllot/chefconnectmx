<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\Ports\Cms\PageListFilter;
use App\Domain\Cms\PageStatus;
use App\Domain\Cms\PageTemplate;

/** `GET /admin/cms/pages?q&status&locale&template&sort&page&perPage`. */
final class ListPagesRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'in:draft,published,scheduled,archived'],
            'locale' => ['nullable', 'string', 'in:es,en'],
            'template' => ['nullable', 'string', 'in:default,landing,legal,home'],
            'sort' => ['nullable', 'string', 'in:updatedAt,-updatedAt,title,-title,path,-path,publishedAt,-publishedAt'],
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function filter(): PageListFilter
    {
        return new PageListFilter(
            q: $this->text('q'),
            status: PageStatus::tryFrom((string) $this->text('status')),
            locale: $this->localeOf(),
            template: PageTemplate::tryFrom((string) $this->text('template')),
            sort: $this->text('sort') ?? '-updatedAt',
            page: $this->pageNumber(),
            perPage: $this->perPage(20),
        );
    }
}
