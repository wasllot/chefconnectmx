<?php

declare(strict_types=1);

namespace App\Domain\Rules;

/** Requisitos para ser aliado y para publicar el perfil (RF-16). */
final readonly class AllyRules
{
    public function __construct(
        public int $minExperienceYears = 2,
        public IntRange $bioWords = new IntRange(80, 120),
        public int $minGalleryPhotos = 3,
        /** Avisos por contratación externa tras los cuales se da de baja. */
        public int $warningsBeforeRemoval = 2,
    ) {}
}
