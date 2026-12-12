<?php

declare(strict_types=1);

namespace App\Infrastructure\System;

use App\Application\Ports\IdGenerator;
use Ramsey\Uuid\Uuid;

final class UuidIdGenerator implements IdGenerator
{
    /** Alfabeto sin caracteres ambiguos (0/O, 1/I/L) para que el folio se pueda dictar por teléfono. */
    private const FOLIO_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    public function uuid(): string
    {
        return Uuid::uuid7()->toString();
    }

    public function folio(): string
    {
        $max = strlen(self::FOLIO_ALPHABET) - 1;
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::FOLIO_ALPHABET[random_int(0, $max)];
        }

        return 'CCMX-'.$code;
    }
}
