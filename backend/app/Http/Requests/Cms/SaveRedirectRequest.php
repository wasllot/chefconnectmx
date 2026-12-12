<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\RedirectDraft;
use App\Application\UseCases\Seo\SaveRedirectInput;
use App\Domain\Seo\Redirects\RedirectMatchType;

/** `POST /admin/redirects`: `{ source, target, statusCode?, matchType?, preserveQuery?, isActive?, note? }`. */
final class SaveRedirectRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'source' => ['required', 'string', 'max:255'],
            'target' => ['nullable', 'string', 'max:500'],
            'statusCode' => ['nullable', 'integer', 'in:301,302,307,308,410,451'],
            'matchType' => ['nullable', 'string', 'in:exact,prefix,regex'],
            'preserveQuery' => ['nullable', 'boolean'],
            'isActive' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function toInput(): SaveRedirectInput
    {
        return new SaveRedirectInput($this->actor(), new RedirectDraft(
            source: (string) $this->text('source'),
            target: $this->text('target') ?? '',
            statusCode: $this->number('statusCode') ?? 301,
            matchType: RedirectMatchType::tryFrom((string) $this->text('matchType')) ?? RedirectMatchType::Exact,
            preserveQuery: $this->flag('preserveQuery') ?? true,
            isActive: $this->flag('isActive') ?? true,
            note: $this->text('note'),
        ));
    }
}
