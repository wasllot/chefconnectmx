<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\Redirects\RedirectMatchType;
use App\Domain\Seo\Redirects\RedirectRule;
use DateTimeImmutable;

/** Redirecciones. */
interface RedirectRepository
{
    public function find(string $id): ?RedirectRule;

    public function findBySource(RedirectMatchType $type, string $source): ?RedirectRule;

    public function insert(RedirectRule $rule): void;

    public function update(RedirectRule $rule): void;

    public function delete(string $id): void;

    /**
     * Activas, en el orden del motor (exactas, prefijos, expresiones por antigüedad).
     *
     * @return list<RedirectRule>
     */
    public function active(): array;

    /** Apunta a `$newTarget` las redirecciones que iban a `$oldTarget` (evita cadenas al mover una página). */
    public function retarget(string $oldTarget, string $newTarget, DateTimeImmutable $now): int;

    /** Borra las redirecciones exactas con ese origen (la ruta vuelve a tener contenido). */
    public function deleteExactSource(string $source): int;
}
