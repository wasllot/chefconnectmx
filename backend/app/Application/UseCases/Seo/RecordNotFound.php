<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\NotFoundLog;
use App\Domain\Seo\NotFound\NotFoundFilter;

/**
 * Registra una visita a una ruta 404 del front (normalizada; del referente solo se guarda el host). Los sondeos de bots
 * (`/wp-login.php`, `/.env`, `*.php`…) se descartan sin guardar.
 */
final class RecordNotFound
{
    public function __construct(
        private readonly NotFoundLog $log,
        private readonly Clock $clock,
    ) {}

    /** ¿Se registró? (false = ruta ignorada). */
    public function execute(RecordNotFoundInput $input): bool
    {
        $path = NotFoundFilter::normalize($input->path);
        if (NotFoundFilter::shouldIgnore($path)) {
            return false;
        }
        $this->log->record($path, $input->locale, NotFoundFilter::referrerHost($input->referrer), $this->clock->now());

        return true;
    }
}
