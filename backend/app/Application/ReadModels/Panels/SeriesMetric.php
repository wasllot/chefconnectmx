<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

/** Métricas de las series de tiempo del administrador y la fecha por la que se cuenta cada una. */
enum SeriesMetric: string
{
    /** Reservas creadas (`created_at`). */
    case Requests = 'requests';
    /** Reservas pagadas (`paid_at`). */
    case Paid = 'paid';
    /** Σ total de las pagadas (`paid_at`), en centavos. */
    case Gmv = 'gmv';
    /** Σ comisión de las pagadas que no terminaron canceladas o reembolsadas (`paid_at`), en centavos. */
    case Commission = 'commission';
    /** Reservas realizadas (`completed_at`). */
    case Completed = 'completed';
    /** Reservas canceladas (`cancelled_at`). */
    case Cancelled = 'cancelled';
    /** Reclamaciones abiertas (`claims.created_at`). */
    case Claims = 'claims';
}
