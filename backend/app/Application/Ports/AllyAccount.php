<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use DateTimeImmutable;

/** Cuenta de aliado (lo mínimo para decidir sobre su estatus y publicación). */
final readonly class AllyAccount
{
    public function __construct(
        public string $id,
        public string $userId,
        public string $displayName,
        public string $slug,
        public AllyType $type,
        public AllyStatus $status,
        public ?DateTimeImmutable $publishedAt,
    ) {}
}
