<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Domain\Cms\VersionKind;

/** `GET /admin/cms/pages/{id}/versions?kind&limit` (por defecto las 50 más recientes; máximo 200). */
final class ListVersionsRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'kind' => ['nullable', 'string', 'in:autosave,draft,published'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:200'],
        ];
    }

    public function kind(): ?VersionKind
    {
        return VersionKind::tryFrom((string) $this->text('kind'));
    }

    public function limit(): int
    {
        return $this->number('limit') ?? 50;
    }
}
