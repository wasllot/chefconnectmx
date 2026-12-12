<?php

declare(strict_types=1);

namespace App\Http\Requests\Cms;

use App\Application\UseCases\Seo\SaveSeoMetaInput;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Locale;

/**
 * `PUT /admin/seo/meta/{entityType}/{entityId}?locale=`: los campos de `seo_meta` a cambiar (solo los enviados cambian). La
 * semántica (canonical de este sitio, schema permitido, imagen existente…) la valida el caso de uso.
 */
final class SeoMetaRequest extends CmsRequest
{
    private const FIELDS = [
        'seoTitle', 'metaDescription', 'focusKeyphrase', 'relatedKeyphrases', 'canonicalUrl', 'robotsIndex', 'robotsFollow',
        'robotsAdvanced', 'ogTitle', 'ogDescription', 'ogImageMediaId', 'twitterCard', 'schemaType', 'schemaOverrides',
        'breadcrumbTitle', 'cornerstone', 'sitemapInclude', 'scoreSeo', 'scoreReadability', 'analysisSnapshot',
    ];

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', 'in:es,en'],
            'seoTitle' => ['sometimes', 'nullable', 'string', 'max:160'],
            'metaDescription' => ['sometimes', 'nullable', 'string', 'max:320'],
            'focusKeyphrase' => ['sometimes', 'nullable', 'string', 'max:100'],
            'relatedKeyphrases' => ['sometimes', 'array', 'max:4'],
            'relatedKeyphrases.*' => ['string', 'max:100'],
            'canonicalUrl' => ['sometimes', 'nullable', 'string', 'max:500'],
            'robotsIndex' => ['sometimes', 'boolean'],
            'robotsFollow' => ['sometimes', 'boolean'],
            'robotsAdvanced' => ['sometimes', 'array'],
            'ogTitle' => ['sometimes', 'nullable', 'string', 'max:160'],
            'ogDescription' => ['sometimes', 'nullable', 'string', 'max:320'],
            'ogImageMediaId' => ['sometimes', 'nullable', 'string', 'uuid'],
            'twitterCard' => ['sometimes', 'string', 'in:summary,summary_large_image'],
            'schemaType' => ['sometimes', 'nullable', 'string', 'max:40'],
            'schemaOverrides' => ['sometimes', 'array'],
            'breadcrumbTitle' => ['sometimes', 'nullable', 'string', 'max:120'],
            'cornerstone' => ['sometimes', 'boolean'],
            'sitemapInclude' => ['sometimes', 'boolean'],
            'scoreSeo' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'scoreReadability' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'analysisSnapshot' => ['sometimes', 'nullable', 'array'],
        ];
    }

    public function toInput(SeoEntityType $type, string $entityId): SaveSeoMetaInput
    {
        $changes = [];
        foreach (self::FIELDS as $field) {
            if ($this->has($field) || array_key_exists($field, $this->all())) {
                $value = $this->input($field);
                // Los booleanos llegan como true/false en JSON y como "1"/"0" en formularios.
                if (in_array($field, ['robotsIndex', 'robotsFollow', 'cornerstone', 'sitemapInclude'], true)) {
                    $value = filter_var($value, FILTER_VALIDATE_BOOL);
                } elseif (in_array($field, ['scoreSeo', 'scoreReadability'], true)) {
                    $value = $value === null ? null : (int) $value;
                }
                $changes[$field] = $value;
            }
        }

        return new SaveSeoMetaInput($this->actor(), $type, $entityId, $this->localeOf() ?? Locale::default(), $changes);
    }
}
