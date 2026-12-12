<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\SaveSeoTemplatesInput;

/** `PUT /admin/seo/templates`: `{ templates: [{ entityType, locale, titleTpl, descriptionTpl, ogTitleTpl?, ogDescriptionTpl?, robotsDefault?, schemaType? }] }`. */
final class SaveSeoTemplatesRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'templates' => ['required', 'array', 'min:1', 'max:20'],
            'templates.*.entityType' => ['required', 'string', 'in:page,ally,zone,occasion,listing'],
            'templates.*.locale' => ['required', 'string', 'in:es,en'],
            'templates.*.titleTpl' => ['required', 'string', 'max:255'],
            'templates.*.descriptionTpl' => ['nullable', 'string', 'max:500'],
            'templates.*.ogTitleTpl' => ['nullable', 'string', 'max:255'],
            'templates.*.ogDescriptionTpl' => ['nullable', 'string', 'max:500'],
            'templates.*.robotsDefault' => ['nullable', 'array'],
            'templates.*.robotsDefault.index' => ['nullable', 'boolean'],
            'templates.*.robotsDefault.follow' => ['nullable', 'boolean'],
            'templates.*.schemaType' => ['nullable', 'string', 'max:40'],
        ];
    }

    public function toInput(): SaveSeoTemplatesInput
    {
        /** @var list<array<string, mixed>> $templates */
        $templates = array_values(array_filter((array) $this->input('templates', []), 'is_array'));

        return new SaveSeoTemplatesInput($this->actor(), $templates);
    }
}
