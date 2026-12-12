<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use DateTimeImmutable;

/** Fila de la tabla de aliados del administrador, con su desempeño. */
final readonly class AdminAllyRow
{
    /**
     * @param  list<string>  $zones  Nombres de las zonas que atiende.
     */
    public function __construct(
        public string $allyId,
        public string $userId,
        public string $displayName,
        public string $slug,
        public AllyType $type,
        public AllyStatus $status,
        public ?DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $approvedAt,
        public DateTimeImmutable $createdAt,
        public string $email,
        public string $phone,
        public int $warnings,
        public array $zones,
        public bool $hasPayoutAccount,
        public ?float $rating,
        public int $reviews,
        /** Todas sus reservas. */
        public int $requests,
        /** Realizadas (`completed` + `settled`). */
        public int $completed,
        public ?float $acceptanceRate,
    ) {}
}
