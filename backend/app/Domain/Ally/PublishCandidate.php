<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/** Lo que se sabe del perfil de un aliado para decidir si se puede publicar. */
final readonly class PublishCandidate
{
    public function __construct(
        public string $bio,
        public int $galleryPhotoCount,
        public int $activePackageCount,
        public int $zoneCount,
        public bool $hasPayoutAccount,
        public int $availabilityWindowCount,
    ) {}
}
