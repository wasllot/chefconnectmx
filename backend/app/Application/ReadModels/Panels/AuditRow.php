<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use DateTimeImmutable;

/** Un renglón de la bitácora (`audit_log`). */
final readonly class AuditRow
{
    /**
     * @param  array<string, mixed>  $detail
     */
    public function __construct(
        public int $id,
        public ?PersonRef $actor,
        public string $action,
        public string $entity,
        public ?string $entityId,
        public array $detail,
        public DateTimeImmutable $createdAt,
    ) {}
}
