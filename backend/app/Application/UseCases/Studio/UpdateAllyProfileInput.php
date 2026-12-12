<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;

final readonly class UpdateAllyProfileInput
{
    /**
     * @param  Locale  $sourceLocale  Idioma en el que el aliado está escribiendo (el otro se traduce si queda vacío).
     * @param  list<string>  $languages
     * @param  list<string>  $zoneIds
     * @param  list<string>  $cuisineIds
     */
    public function __construct(
        public Actor $actor,
        public Locale $sourceLocale,
        public LocalizedText $headline,
        public LocalizedText $bio,
        public array $languages,
        public ?string $transport,
        public ?string $certifications,
        public ?string $specialConditions,
        public int $maxEventsPerWeek,
        public array $zoneIds,
        public array $cuisineIds,
        public bool $retranslate = false,
    ) {}
}
