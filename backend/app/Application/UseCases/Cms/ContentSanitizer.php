<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\HtmlSanitizer;
use App\Domain\Cms\PageContent;
use App\Domain\Cms\StringSite;

/** Sanea, al guardar, el HTML de los campos de texto enriquecido que declara el catálogo (`shared/cms-blocks.json`). */
final class ContentSanitizer
{
    public function __construct(
        private readonly HtmlSanitizer $html,
        private readonly CmsSettings $settings,
    ) {}

    public function page(PageContent $content): PageContent
    {
        return $content->mapStrings(
            fn (string $value, StringSite $site): string => $this->settings->catalog->isRichText($site->blockType, $site->fieldPath)
                ? $this->html->sanitize($value)
                : $value,
        );
    }

    /**
     * @param  list<array<string, mixed>>  $components
     * @return list<array<string, mixed>>
     */
    public function components(array $components): array
    {
        $clean = $this->page(PageContent::fromArray(['puck' => ['content' => $components]]))->components();

        return array_values(array_filter($clean, 'is_array'));
    }
}
