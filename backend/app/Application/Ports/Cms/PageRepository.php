<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\Page;
use App\Domain\Cms\PagePath;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\VersionKind;
use App\Domain\Shared\Locale;
use DateTimeImmutable;

/** Páginas del builder y sus versiones (lado de escritura). */
interface PageRepository
{
    /** La página (también archivada), o null. */
    public function find(string $id): ?Page;

    /** Como `find`, con candado de escritura (`FOR UPDATE`): úsalo dentro de `CmsTransaction::run`. */
    public function lock(string $id): ?Page;

    /** Página no archivada en esa ruta e idioma (cualquier estado). */
    public function findByPath(Locale $locale, PagePath $path): ?Page;

    public function insert(Page $page): void;

    public function update(Page $page): void;

    /**
     * Páginas no archivadas de un grupo de traducción.
     *
     * @return list<Page>
     */
    public function inGroup(string $translationGroupId): array;

    public function latestVersion(string $pageId): ?PageVersion;

    public function version(string $pageId, int $versionNo): ?PageVersion;

    public function versionById(string $versionId): ?PageVersion;

    public function insertVersion(PageVersion $version): void;

    public function setVersionKind(string $versionId, VersionKind $kind): void;

    /**
     * Borra los autoguardados más viejos y deja los `$keep` más recientes (nunca los de `$protectedIds`).
     *
     * @param  list<string>  $protectedIds
     */
    public function pruneAutosaves(string $pageId, int $keep, array $protectedIds): int;

    /**
     * Páginas con una publicación programada vencida.
     *
     * @return list<string>
     */
    public function dueForPublish(DateTimeImmutable $now): array;

    /**
     * Páginas publicadas con una despublicación programada vencida.
     *
     * @return list<string>
     */
    public function dueForUnpublish(DateTimeImmutable $now): array;
}
