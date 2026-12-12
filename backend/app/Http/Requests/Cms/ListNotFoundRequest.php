<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\Ports\Cms\NotFoundListFilter;
use App\Domain\Seo\NotFound\NotFoundStatus;

/** `GET /admin/seo/not-found?status&q&sort&page&perPage`. */
final class ListNotFoundRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'string', 'in:open,ignored,redirected'],
            'q' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', 'string', 'in:hits,-hits,lastSeenAt,-lastSeenAt,path,-path'],
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function filter(): NotFoundListFilter
    {
        return new NotFoundListFilter(
            status: NotFoundStatus::tryFrom((string) $this->text('status')),
            q: $this->text('q'),
            sort: $this->text('sort') ?? '-hits',
            page: $this->pageNumber(),
            perPage: $this->perPage(50),
        );
    }
}
