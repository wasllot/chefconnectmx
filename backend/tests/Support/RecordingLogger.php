<?php

declare(strict_types=1);

namespace Tests\Support;

use Psr\Log\AbstractLogger;
use Stringable;

/** Registro en memoria para afirmar sobre lo que el código dejó en el log. */
final class RecordingLogger extends AbstractLogger
{
    /** @var list<array{level: string, message: string, context: array<mixed>}> */
    public array $entries = [];

    /** @param  array<mixed>  $context */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->entries[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }

    /** ¿Hubo alguna entrada de este nivel cuyo mensaje contenga el texto? */
    public function has(string $level, string $needle = ''): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry['level'] === $level && str_contains($entry['message'], $needle)) {
                return true;
            }
        }

        return false;
    }
}
