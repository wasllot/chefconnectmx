<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\Ports\Cms\RedirectListFilter;
use App\Domain\Seo\Redirects\RedirectOrigin;

/** `GET /admin/redirects?q&origin&active&page&perPage`. */
final class ListRedirectsRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:255'],
            'origin' => ['nullable', 'string', 'in:manual,auto_slug_change,import'],
            'active' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function filter(): RedirectListFilter
    {
        return new RedirectListFilter(
            q: $this->text('q'),
            origin: RedirectOrigin::tryFrom((string) $this->text('origin')),
            active: $this->flag('active'),
            page: $this->pageNumber(),
            perPage: $this->perPage(50),
        );
    }
}
