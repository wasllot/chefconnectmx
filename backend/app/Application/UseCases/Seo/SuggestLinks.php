<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\CmsQueries;
use App\Application\Ports\Cms\SeoEntityDirectory;
use App\Domain\Shared\Text;

/** Sugerencias de enlaces internos al escribir (§3.5.9): páginas publicadas y aliados, zonas y ocasiones del idioma. */
final class SuggestLinks
{
    public function __construct(
        private readonly CmsQueries $pages,
        private readonly SeoEntityDirectory $directory,
    ) {}

    /** @return list<LinkSuggestion> */
    public function execute(SuggestLinksInput $input): array
    {
        $q = Text::trim($input->q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $limit = max(1, min(30, $input->limit));
        $suggestions = [];
        foreach ($this->pages->searchPublished($q, $input->locale, $limit) as $page) {
            $suggestions[] = new LinkSuggestion($page->title, $page->path->localized($input->locale), 'page');
        }
        foreach ($this->directory->search($q, $input->locale, $limit) as $entity) {
            $path = $entity->paths[$input->locale->value] ?? null;
            if ($path !== null) {
                $suggestions[] = new LinkSuggestion($entity->label, '/'.$input->locale->value.($path === '/' ? '' : $path), $entity->type->value);
            }
        }

        return array_slice($suggestions, 0, $limit);
    }
}
