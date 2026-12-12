<?php

declare(strict_types=1);

namespace App\Domain\Ally;

use App\Domain\Rules\BusinessRules;

/**
 * Qué se puede afirmar públicamente de la verificación de un aliado (P-02): cada punto se muestra SOLO si hay evidencia
 * guardada que lo respalde (prometer solo lo verificable). La fecha de revisión es la de la aprobación de su solicitud.
 */
final class AllyVerification
{
    /**
     * Puntos respaldados por la evidencia, en el orden de `VerificationCheck::cases()`.
     *
     * @return list<VerificationCheck>
     */
    public static function passedChecks(VerificationEvidence $evidence, BusinessRules $rules): array
    {
        $passed = [];
        foreach (VerificationCheck::cases() as $check) {
            if (self::passes($check, $evidence, $rules)) {
                $passed[] = $check;
            }
        }

        return $passed;
    }

    public static function passes(VerificationCheck $check, VerificationEvidence $evidence, BusinessRules $rules): bool
    {
        return match ($check) {
            VerificationCheck::Identity => $evidence->hasDocument(AllyDocumentType::Ine),
            VerificationCheck::Address => $evidence->hasDocument(AllyDocumentType::ProofOfAddress),
            VerificationCheck::TaxIds => $evidence->hasCurp
                && $evidence->hasRfc
                && $evidence->hasDocument(AllyDocumentType::TaxCertificate),
            VerificationCheck::Experience => $evidence->experienceYears >= $rules->ally->minExperienceYears
                && $evidence->hasDocument(AllyDocumentType::Cv),
            VerificationCheck::PayoutAccount => $evidence->hasClabe,
        };
    }
}
