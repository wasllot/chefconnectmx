<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use DateTimeImmutable;

/** El aliado cuyo panel se consulta. */
final readonly class AllySummary
{
    public function __construct(
        public string $allyId,
        public string $userId,
        public string $displayName,
        public AllyType $type,
        public AllyStatus $status,
        public ?DateTimeImmutable $publishedAt,
    ) {}
}
