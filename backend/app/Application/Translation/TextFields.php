<?php

declare(strict_types=1);

namespace App\Application\Translation;

use App\Domain\Shared\InvariantError;
use App\Domain\Shared\LocalizedText;

/**
 * Textos bilingües con nombre (`TextFields` del TS: `Record<string, LocalizedText>`), p. ej.
 * `new TextFields(['headline' => $h, 'bio' => $b])`. Es lo que `Translations::complete` recibe y devuelve.
 */
final readonly class TextFields
{
    /**
     * @param  array<string, LocalizedText>  $fields
     */
    public function __construct(public array $fields) {}

    /** El texto de un campo; pedir uno que no existe es un bug. */
    public function get(string $key): LocalizedText
    {
        return $this->fields[$key] ?? throw new InvariantError("TextFields no tiene el campo {$key}", ['key' => $key]);
    }

    /**
     * @return array<string, LocalizedText>
     */
    public function all(): array
    {
        return $this->fields;
    }
}
