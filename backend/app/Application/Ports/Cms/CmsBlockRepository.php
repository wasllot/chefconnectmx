<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\CmsBlock;

/** Bloques reutilizables y qué páginas los usan. */
interface CmsBlockRepository
{
    public function find(string $id): ?CmsBlock;

    public function insert(CmsBlock $block): void;

    public function update(CmsBlock $block): void;

    public function delete(string $id): void;

    public function isInUse(string $id): bool;

    /**
     * Reemplaza los bloques que usa una página (los ids inexistentes se ignoran).
     *
     * @param  list<string>  $blockIds
     */
    public function replacePageUsages(string $pageId, array $blockIds): void;
}
