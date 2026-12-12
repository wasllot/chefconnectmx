<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

/** Cola de trabajo: los pendientes (vencidos primero, luego los más antiguos) y cuántos hay de cada tipo. */
final readonly class WorkQueue
{
    /**
     * @param  list<QueueItem>  $items
     * @param  array<string, int>  $counts  `QueueKind` → cuántos (siempre están todos los tipos).
     */
    public function __construct(
        public array $items,
        public array $counts,
    ) {}
}
