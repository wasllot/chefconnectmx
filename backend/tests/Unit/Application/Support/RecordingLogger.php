<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/** Logger PSR-3 que guarda todo lo que recibe, para afirmar sobre él en las pruebas. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: mixed, message: string, context: array<mixed>}> */
    public array $records = [];

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
    }
}
