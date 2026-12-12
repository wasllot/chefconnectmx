<?php

declare(strict_types=1);

namespace App\Domain\Risk;

/** Por qué se retienen los pagos a un aliado (M-06). */
enum PayoutHoldKind: string
{
    /** Cambió su CLABE: el siguiente pago espera `RiskRules::$clabeChangeHoldHours`. */
    case ClabeChange = 'clabe_change';
    /** Demasiados cambios de CLABE en la ventana: bloqueado hasta que el administrador lo revise. */
    case Velocity = 'velocity';
}
