<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Application\Ports\ClaimStatus;
use App\Domain\Booking\ClaimType;
use DateTimeImmutable;

/** Fila de la tabla de reclamaciones (abiertas y resueltas). */
final readonly class AdminClaimRow
{
    /**
     * @param  list<string>  $evidencePaths
     */
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $folio,
        public ClaimType $type,
        public ClaimStatus $status,
        public string $description,
        public ?string $resolution,
        public string $openedByName,
        public string $allyName,
        public array $evidencePaths,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $resolvedAt,
        public ?string $resolvedByName,
    ) {}
}
