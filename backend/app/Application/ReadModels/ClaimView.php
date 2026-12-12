<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Application\Ports\ClaimStatus;
use App\Domain\Booking\ClaimType;
use DateTimeImmutable;

/** Reclamación tal como la ve el administrador. */
final readonly class ClaimView
{
    /**
     * @param  list<string>  $evidencePaths
     */
    public function __construct(
        public string $id,
        public string $bookingId,
        public string $folio,
        public ClaimType $type,
        public string $description,
        public ClaimStatus $status,
        public ?string $resolution,
        public string $openedByName,
        public string $allyName,
        public array $evidencePaths,
        public DateTimeImmutable $createdAt,
    ) {}
}
