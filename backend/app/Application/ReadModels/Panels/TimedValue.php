<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use DateTimeImmutable;

/** Un hecho de una serie de tiempo: cuándo ocurrió y cuánto suma (1 para conteos; centavos para dinero). */
final readonly class TimedValue
{
    public function __construct(
        public DateTimeImmutable $at,
        public int $value,
    ) {}
}
