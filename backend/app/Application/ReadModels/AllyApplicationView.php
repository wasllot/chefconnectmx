<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use DateTimeImmutable;

/** Solicitud de alta tal como la revisa el administrador. `curp` y `rfc` van en claro (el lector los descifra). */
final readonly class AllyApplicationView
{
    /**
     * @param  list<string>  $languages
     * @param  list<AllyApplicationDocumentView>  $documents
     */
    public function __construct(
        public string $allyId,
        public string $displayName,
        public AllyType $type,
        public AllyStatus $status,
        public int $experienceYears,
        public array $languages,
        public string $applicantName,
        public string $applicantEmail,
        public string $applicantPhone,
        public ?string $curp,
        public ?string $rfc,
        public ?string $reviewNote,
        public DateTimeImmutable $createdAt,
        public array $documents,
    ) {}
}
