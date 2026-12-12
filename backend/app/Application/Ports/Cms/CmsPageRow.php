<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\Page;

/** Fila del listado de páginas del panel: la página, su última versión, puntajes SEO y sus traducciones. */
final readonly class CmsPageRow
{
    /** @param  list<PageTranslationRef>  $translations  Las otras páginas del grupo (sin la propia). */
    public function __construct(
        public Page $page,
        public int $latestVersionNo,
        public bool $hasUnpublishedChanges,
        public ?int $scoreSeo,
        public ?int $scoreReadability,
        public array $translations,
    ) {}
}
