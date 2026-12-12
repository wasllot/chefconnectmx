<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\UpdateRedirectInput;
use App\Domain\Seo\Redirects\RedirectMatchType;

/** `PATCH /admin/redirects/{id}`: cualquiera de los campos de la redirección. */
final class UpdateRedirectRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'source' => ['sometimes', 'string', 'max:255'],
            'target' => ['sometimes', 'nullable', 'string', 'max:500'],
            'statusCode' => ['sometimes', 'integer', 'in:301,302,307,308,410,451'],
            'matchType' => ['sometimes', 'string', 'in:exact,prefix,regex'],
            'preserveQuery' => ['sometimes', 'boolean'],
            'isActive' => ['sometimes', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    public function toInput(string $id): UpdateRedirectInput
    {
        return new UpdateRedirectInput(
            actor: $this->actor(),
            id: $id,
            source: $this->text('source'),
            target: $this->sent('target') ? ($this->text('target') ?? '') : null,
            statusCode: $this->number('statusCode'),
            matchType: RedirectMatchType::tryFrom((string) $this->text('matchType')),
            preserveQuery: $this->flag('preserveQuery'),
            isActive: $this->flag('isActive'),
            note: $this->sent('note') ? ($this->text('note') ?? '') : null,
        );
    }
}
