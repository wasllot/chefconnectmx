<?php

declare(strict_types=1);

namespace App\Domain\Rules;

use App\Domain\Shared\InvariantError;

/**
 * Reglas configurables de dinero y riesgo (F5: M-03 reclamaciones, M-04 contracargos, M-06 antifraude de CLABE). Viven aparte de
 * `BusinessRules` porque no se muestran en el sitio público (`GET /meta`); se ajustan en `config/chefconnect.php` → `risk`.
 *
 * Los valores por defecto son supuestos documentados en docs/API-F5-DINERO.md (para ASSUMPTIONS):
 *  - 48 h para que el aliado responda una reclamación (Take a Chef da 24 h hábiles por parte; aquí se usan horas corridas).
 *  - 5 archivos de evidencia por parte y por envío, de hasta 8 MiB cada uno (el límite de `UploadValidator`).
 *  - 10 días corridos para documentar un contracargo (Mercado Pago fija el plazo real en cada disputa; se usa el menor).
 *  - 72 h de retención del siguiente pago tras cambiar la CLABE.
 *  - Más de 2 cambios de CLABE en 30 días bloquean los pagos hasta revisión.
 */
final readonly class RiskRules
{
    public function __construct(
        /** Horas que tiene el aliado para responder una reclamación (desde que se abre). */
        public int $claimAllyResponseHours = 48,
        /** Archivos de evidencia que acepta cada envío (al abrir o al responder). */
        public int $claimEvidenceMaxFiles = 5,
        /** Tamaño máximo de cada archivo de evidencia, en bytes. */
        public int $claimEvidenceMaxBytes = 8 * 1024 * 1024,
        /** Días corridos para documentar un contracargo ante la pasarela. */
        public int $disputeResponseDays = 10,
        /** Horas que se retiene el siguiente pago después de cambiar la CLABE. */
        public int $clabeChangeHoldHours = 72,
        /** Cambios de CLABE permitidos en la ventana; uno más bloquea los pagos hasta que el administrador lo revise. */
        public int $clabeVelocityMaxChanges = 2,
        /** Ventana de la regla de velocidad, en días. */
        public int $clabeVelocityWindowDays = 30,
    ) {
        foreach ([
            'claimAllyResponseHours' => $claimAllyResponseHours,
            'claimEvidenceMaxFiles' => $claimEvidenceMaxFiles,
            'claimEvidenceMaxBytes' => $claimEvidenceMaxBytes,
            'disputeResponseDays' => $disputeResponseDays,
            'clabeVelocityMaxChanges' => $clabeVelocityMaxChanges,
            'clabeVelocityWindowDays' => $clabeVelocityWindowDays,
        ] as $name => $value) {
            if ($value < 1) {
                throw new InvariantError("La regla {$name} debe ser mayor que cero", ['value' => $value]);
            }
        }
        if ($clabeChangeHoldHours < 0) {
            throw new InvariantError('La retención por cambio de CLABE no puede ser negativa');
        }
    }

    /**
     * Reglas por defecto con los ajustes de la configuración (`null` = valor por defecto).
     */
    public static function create(
        ?int $claimAllyResponseHours = null,
        ?int $claimEvidenceMaxFiles = null,
        ?int $disputeResponseDays = null,
        ?int $clabeChangeHoldHours = null,
        ?int $clabeVelocityMaxChanges = null,
    ): self {
        $base = new self;

        return new self(
            claimAllyResponseHours: $claimAllyResponseHours ?? $base->claimAllyResponseHours,
            claimEvidenceMaxFiles: $claimEvidenceMaxFiles ?? $base->claimEvidenceMaxFiles,
            disputeResponseDays: $disputeResponseDays ?? $base->disputeResponseDays,
            clabeChangeHoldHours: $clabeChangeHoldHours ?? $base->clabeChangeHoldHours,
            clabeVelocityMaxChanges: $clabeVelocityMaxChanges ?? $base->clabeVelocityMaxChanges,
        );
    }
}
