<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;

/** Fila de la lista de aliados del administrador. */
final readonly class AllyAdminRow
{
    public function __construct(
        public string $allyId,
        public string $displayName,
        public string $slug,
        public AllyType $type,
        public AllyStatus $status,
        public bool $published,
        public string $email,
        public int $warnings,
    ) {}
}
