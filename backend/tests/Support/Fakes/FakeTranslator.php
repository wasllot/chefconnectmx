<?php

declare(strict_types=1);

namespace Tests\Support\Fakes;

use App\Application\Ports\TranslationService;
use App\Domain\Shared\Locale;
use RuntimeException;

/** Traductor simulado (equivale al del TS): antepone el idioma de destino (`[en] texto`) y registra cada llamada. */
final class FakeTranslator implements TranslationService
{
    /** @var list<array{fields: array<string, string>, from: Locale, to: Locale}> */
    public array $calls = [];

    public bool $fail = false;

    public function translate(array $fields, Locale $from, Locale $to): array
    {
        if ($this->fail) {
            throw new RuntimeException('API de traducción caída');
        }
        $this->calls[] = ['fields' => $fields, 'from' => $from, 'to' => $to];

        return array_map(static fn (string $value): string => "[{$to->value}] {$value}", $fields);
    }
}
