<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Enlace del correo recién canjeado: de quién es y para qué servía. */
final readonly class ConsumedEmailLink
{
    public function __construct(
        public string $userId,
        public EmailLinkType $type,
    ) {}
}
