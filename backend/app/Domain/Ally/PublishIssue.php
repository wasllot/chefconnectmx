<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/** Pendiente que impide publicar el perfil del aliado (ver `PublishReadiness::evaluate`). */
enum PublishIssue: string
{
    case BioTooShort = 'bio_too_short';
    case BioTooLong = 'bio_too_long';
    case MissingGalleryPhotos = 'missing_gallery_photos';
    case PackageCountOutOfRange = 'package_count_out_of_range';
    case NoZones = 'no_zones';
    case NoPayoutAccount = 'no_payout_account';
    case NoAvailability = 'no_availability';
}
