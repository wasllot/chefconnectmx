<?php

declare(strict_types=1);

namespace App\Domain\Ally;

/**
 * Puntos de la verificación de un aliado que se pueden mostrar en su perfil público (P-02). Solo lo que el equipo de verdad
 * revisa con evidencia guardada; nunca el dato en sí (la CURP, el RFC o la CLABE no salen de la base).
 */
enum VerificationCheck: string
{
    /** Identificación oficial (INE). */
    case Identity = 'identity';
    /** Comprobante de domicilio. */
    case Address = 'address';
    /** CURP y RFC con formato válido, más la constancia de situación fiscal. */
    case TaxIds = 'tax_ids';
    /** Experiencia mínima (`AllyRules::minExperienceYears`) respaldada por su CV. */
    case Experience = 'experience';
    /** CLABE con dígito verificador válido para recibir sus pagos. */
    case PayoutAccount = 'payout_account';
}
