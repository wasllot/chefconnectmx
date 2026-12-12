<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Support;

use App\Application\Ports\TranslationService;
use App\Domain\Shared\Locale;
use Closure;

/** Traductor falso que registra las llamadas (equivale a `FakeTranslator` de la prueba del TS). Por defecto antepone "EN:". */
final class FakeTranslator implements TranslationService
{
    /** @var list<array<string, string>> */
    public array $calls = [];

    /**
     * @param  (Closure(array<string, string>): array<string, string>)|null  $behaviour
     */
    public function __construct(private readonly ?Closure $behaviour = null) {}

    public function translate(array $fields, Locale $from, Locale $to): array
    {
        $this->calls[] = $fields;

        return $this->behaviour !== null
            ? ($this->behaviour)($fields)
            : array_map(static fn (string $text): string => "EN:{$text}", $fields);
    }
}
