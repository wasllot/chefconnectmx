<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Support;

use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;

/**
 * Compara instantes exactos (microsegundo), sin importar la zona horaria con la que se construyeron
 * (el `toEqual` sobre `Date` del TS).
 */
trait AssertsInstants
{
    protected function assertInstant(DateTimeImmutable $expected, ?DateTimeImmutable $actual, string $message = ''): void
    {
        $this->assertNotNull($actual, $message !== '' ? $message : 'Se esperaba un instante y llegó null');
        $this->assertSame(
            MexicoTime::epochMicros($expected),
            MexicoTime::epochMicros($actual),
            $message !== '' ? $message : sprintf('Se esperaba %s y llegó %s', $expected->format('c.u'), $actual->format('c.u')),
        );
    }
}
