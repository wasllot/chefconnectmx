<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;

/** Cambios al perfil del aliado (textos ya completados en ambos idiomas). */
final readonly class ProfilePatch
{
    /**
     * @param  list<string>  $languages
     */
    public function __construct(
        public Locale $sourceLocale,
        public LocalizedText $headline,
        public LocalizedText $bio,
        public array $languages,
        public ?string $transport,
        public ?string $certifications,
        public ?string $specialConditions,
        public int $maxEventsPerWeek,
    ) {}
}
