<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\UpdateNotFoundInput;
use App\Domain\Seo\NotFound\NotFoundStatus;

/** `PATCH /admin/seo/not-found/{id}`: `{ status: 'ignored' | 'open' }`. */
final class UpdateNotFoundRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['status' => ['required', 'string', 'in:ignored,open']];
    }

    public function toInput(int $id): UpdateNotFoundInput
    {
        return new UpdateNotFoundInput($this->actor(), $id, NotFoundStatus::tryFrom((string) $this->text('status')) ?? NotFoundStatus::Ignored);
    }
}
