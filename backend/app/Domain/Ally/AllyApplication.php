<?php

declare(strict_types=1);

namespace App\Domain\Ally;

use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Requisitos de la solicitud de alta (`validateAllyApplication` del TS). */
final class AllyApplication
{
    /**
     * Requisitos de la solicitud de alta (RF-16): experiencia mínima y todos los documentos.
     *
     * @return Result<AllyApplicationDraft>
     */
    public static function validate(AllyApplicationDraft $draft, BusinessRules $rules): Result
    {
        if ($draft->yearsOfExperience < $rules->ally->minExperienceYears) {
            return Result::fail(
                ErrorCode::ExperienceBelowMinimum,
                "Se requieren al menos {$rules->ally->minExperienceYears} años de experiencia",
            );
        }

        $missing = [];
        foreach (AllyDocumentType::cases() as $type) {
            if (! in_array($type, $draft->documents, true)) {
                $missing[] = $type->value;
            }
        }

        return $missing === []
            ? Result::ok($draft)
            : Result::fail(ErrorCode::AllyApplicationInvalid, 'Faltan documentos', ['missing' => $missing]);
    }
}
