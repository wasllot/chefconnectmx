<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\SaveSeoSettingsInput;
use App\Domain\Seo\SeoSettings;

/** `PUT /admin/seo/settings`: cualquiera de `siteName`, `separator`, `defaultOgImageMediaId`, `organization`, `robotsTxt`, `llmsTxt`, `verification`. */
final class SaveSeoSettingsRequest extends CmsRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'siteName' => ['sometimes', 'string', 'max:60'],
            'separator' => ['sometimes', 'string', 'max:3'],
            'defaultOgImageMediaId' => ['sometimes', 'nullable', 'string', 'uuid'],
            'organization' => ['sometimes', 'array'],
            'robotsTxt' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'llmsTxt' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'verification' => ['sometimes', 'array'],
        ];
    }

    public function toInput(): SaveSeoSettingsInput
    {
        $changes = [];
        foreach (SeoSettings::KEYS as $key) {
            if (array_key_exists($key, $this->all())) {
                $value = $this->input($key);
                // Los textos largos vacíos llegan como null (ConvertEmptyStringsToNull): se guardan vacíos.
                $changes[$key] = in_array($key, ['robotsTxt', 'llmsTxt'], true) && $value === null ? '' : $value;
                // Lo mismo con los textos de la organización y los códigos de verificación que se dejan vacíos (el panel envía
                // el formulario completo); `logoMediaId` sí admite null.
                if (in_array($key, ['organization', 'verification'], true) && is_array($value)) {
                    foreach ($value as $field => $fieldValue) {
                        if ($fieldValue === null && $field !== 'logoMediaId') {
                            $value[$field] = '';
                        }
                    }
                    $changes[$key] = $value;
                }
            }
        }

        return new SaveSeoSettingsInput($this->actor(), $changes);
    }
}
