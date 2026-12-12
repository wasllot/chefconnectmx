<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Seo\NotFound\NotFoundEntry;
use App\Domain\Seo\NotFound\NotFoundStatus;
use App\Domain\Shared\Locale;
use DateTimeImmutable;

/** Registro de rutas 404 del front (una fila por ruta, con contador). */
interface NotFoundLog
{
    /** Suma una visita a la ruta (la crea si no existía). */
    public function record(string $path, ?Locale $locale, ?string $referrerHost, DateTimeImmutable $now): void;

    public function find(int $id): ?NotFoundEntry;

    public function setStatus(int $id, NotFoundStatus $status, ?string $redirectId): void;
}
