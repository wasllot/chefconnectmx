<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use JsonSerializable;

/** Texto público bilingüe (RF-20): un campo por idioma. */
final readonly class LocalizedText implements JsonSerializable
{
    public function __construct(
        public string $es,
        public string $en,
    ) {}

    /** El texto tal cual está guardado para ese idioma (puede estar vacío). */
    public function get(Locale $locale): string
    {
        return match ($locale) {
            Locale::Es => $this->es,
            Locale::En => $this->en,
        };
    }

    /**
     * Elige el texto del idioma pedido; si está vacío (solo espacios), cae al otro idioma
     * (`pickLocalized` del TS).
     */
    public function pick(Locale $locale): string
    {
        $preferred = $this->get($locale);
        if (Text::trim($preferred) !== '') {
            return $preferred;
        }

        return $this->get($locale->other());
    }

    /**
     * @return array{es: string, en: string}
     */
    public function toArray(): array
    {
        return ['es' => $this->es, 'en' => $this->en];
    }

    /**
     * @return array{es: string, en: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
