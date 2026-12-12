<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

/** Resultado de importar redirecciones: creadas, omitidas (origen ya existente) y errores por línea del CSV. */
final readonly class ImportReport
{
    /** @param  list<array{line: int, message: string}>  $errors */
    public function __construct(
        public int $created,
        public int $skipped,
        public array $errors,
    ) {}
}
