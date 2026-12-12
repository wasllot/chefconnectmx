<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/** Documentos que debe entregar quien solicita ser aliado (RF-16). */
enum AllyDocumentType: string
{
    case Ine = 'ine';
    case ProofOfAddress = 'proof_of_address';
    case Cv = 'cv';
    case ProfessionalPhoto = 'professional_photo';
    case TaxCertificate = 'tax_certificate';
}
