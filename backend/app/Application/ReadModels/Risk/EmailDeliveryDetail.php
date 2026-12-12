<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Risk;

/** Un correo de la bandeja de salida con sus dos versiones (texto y HTML). */
final readonly class EmailDeliveryDetail
{
    public function __construct(
        public EmailDeliveryRow $row,
        public string $text,
        public string $html,
    ) {}
}
