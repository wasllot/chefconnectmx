<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/**
 * Lo que hay guardado de un aliado para decir qué se verificó (P-02). Solo banderas: quien arma la evidencia lee si el dato
 * existe, nunca su contenido.
 */
final readonly class VerificationEvidence
{
    /**
     * @param  list<AllyDocumentType>  $documents  Documentos entregados que no fueron rechazados.
     */
    public function __construct(
        public array $documents,
        public bool $hasCurp,
        public bool $hasRfc,
        public bool $hasClabe,
        public int $experienceYears,
    ) {}

    public function hasDocument(AllyDocumentType $type): bool
    {
        return in_array($type, $this->documents, true);
    }
}
