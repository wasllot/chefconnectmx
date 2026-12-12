<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

/** Una fila "etiqueta: valor" de la tabla de detalles del correo (`DetailRow` del TS). */
final readonly class EmailDetail
{
    public function __construct(
        public string $label,
        public string $value,
    ) {}
}
