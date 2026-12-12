<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Cms\CreatePageInput;
use App\Domain\Cms\PageTemplate;
use App\Domain\Shared\Locale;

/** `POST /admin/cms/pages`: `{ locale, path, title, template, translationGroupId?, fromTemplateId?, parentId? }`. */
final class CreatePageRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', 'in:es,en'],
            'path' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:160'],
            'template' => ['nullable', 'string', 'in:default,landing,legal,home'],
            'translationGroupId' => ['nullable', 'string', 'uuid'],
            'fromTemplateId' => ['nullable', 'string', 'uuid'],
            'parentId' => ['nullable', 'string', 'uuid'],
        ];
    }

    public function toInput(): CreatePageInput
    {
        return new CreatePageInput(
            actor: $this->actor(),
            locale: $this->localeOf() ?? Locale::default(),
            path: (string) $this->text('path'),
            title: (string) $this->text('title'),
            template: PageTemplate::tryFrom((string) $this->text('template')) ?? PageTemplate::Default,
            translationGroupId: $this->text('translationGroupId'),
            fromTemplateId: $this->text('fromTemplateId'),
            parentId: $this->text('parentId'),
        );
    }
}
