<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * Estado de una página del builder.
 *
 *  - `draft`: no se muestra al público (nunca publicada o despublicada).
 *  - `published`: visible; puede tener además una versión programada (`scheduled_version_id`).
 *  - `scheduled`: aún no visible; la tarea `cms:publish-scheduled` la publica en `publish_at`.
 *  - `archived`: borrada para el editor (libera su ruta); se conserva por historial.
 */
enum PageStatus: string
{
    case Draft = 'draft';
    case Published = 'published';
    case Scheduled = 'scheduled';
    case Archived = 'archived';
}
