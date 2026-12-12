<?php

declare(strict_types=1);

namespace App\Domain\Ally;

use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\Text;

/** ¿Está completo el perfil del aliado para publicarse? (`evaluatePublishReadiness` del TS). */
final class PublishReadiness
{
    /** Palabras de un texto: separadas por espacios en blanco, sin vacíos. */
    public static function countWords(string $text): int
    {
        return count(Text::words($text));
    }

    /**
     * Lista de pendientes para que el perfil del aliado sea publicable (flujo del aliado):
     * biografía de 80 a 120 palabras, mínimo 3 fotos, de 3 a 4 paquetes, zonas, CLABE y horario.
     * Devuelve todos los problemas juntos (en este orden) para mostrarlos como lista de verificación;
     * una lista vacía significa que se puede publicar.
     *
     * @return list<PublishIssue>
     */
    public static function evaluate(PublishCandidate $candidate, BusinessRules $rules): array
    {
        $issues = [];
        $words = self::countWords($candidate->bio);
        if ($words < $rules->ally->bioWords->min) {
            $issues[] = PublishIssue::BioTooShort;
        }
        if ($words > $rules->ally->bioWords->max) {
            $issues[] = PublishIssue::BioTooLong;
        }
        if ($candidate->galleryPhotoCount < $rules->ally->minGalleryPhotos) {
            $issues[] = PublishIssue::MissingGalleryPhotos;
        }
        if (! $rules->packages->contains($candidate->activePackageCount)) {
            $issues[] = PublishIssue::PackageCountOutOfRange;
        }
        if ($candidate->zoneCount < 1) {
            $issues[] = PublishIssue::NoZones;
        }
        if (! $candidate->hasPayoutAccount) {
            $issues[] = PublishIssue::NoPayoutAccount;
        }
        if ($candidate->availabilityWindowCount < 1) {
            $issues[] = PublishIssue::NoAvailability;
        }

        return $issues;
    }
}
