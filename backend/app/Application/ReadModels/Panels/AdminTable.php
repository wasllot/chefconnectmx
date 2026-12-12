<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

/** Tablas paginadas del panel de administración y las claves de orden de cada una (la primera es la de omisión). */
enum AdminTable: string
{
    case Bookings = 'bookings';
    case Allies = 'allies';
    case Users = 'users';
    case Refunds = 'refunds';
    case Payouts = 'payouts';
    case Claims = 'claims';
    case Reviews = 'reviews';
    case Audit = 'audit';

    /** @return list<string> */
    public function sortKeys(): array
    {
        return match ($this) {
            self::Bookings => ['createdAt', 'startsAt', 'total', 'folio', 'status'],
            self::Allies => ['name', 'createdAt', 'rating', 'completed', 'warnings'],
            self::Users => ['createdAt', 'name', 'email', 'role'],
            self::Refunds => ['createdAt', 'amount', 'executedAt'],
            self::Payouts => ['paidAt', 'amount'],
            self::Claims => ['createdAt', 'resolvedAt'],
            self::Reviews => ['createdAt', 'rating'],
            self::Audit => ['createdAt'],
        };
    }

    /** Dirección por omisión: alfabética ascendente en aliados; lo más reciente primero en el resto. */
    public function defaultDescending(): bool
    {
        return $this !== self::Allies;
    }

    /**
     * Orden efectivo de una petición: `[clave, descendente]`.
     *
     * @return array{string, bool}
     */
    public function orderOf(PageRequest $page): array
    {
        $sort = $page->sort !== null && in_array($page->sort, $this->sortKeys(), true) ? $page->sort : $this->sortKeys()[0];

        return [$sort, $page->descending ?? $this->defaultDescending()];
    }
}
