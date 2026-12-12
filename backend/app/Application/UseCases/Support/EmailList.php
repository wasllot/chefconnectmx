<?php

declare(strict_types=1);

namespace App\Application\UseCases\Support;

use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Risk\EmailDeliveryRow;

/** La tabla de la bandeja de salida con los tipos de aviso (para el filtro) y cuántos hay en cada estado. */
final readonly class EmailList
{
    /**
     * @param  Page<EmailDeliveryRow>  $page
     * @param  list<string>  $kinds
     * @param  array<string, int>  $counts
     */
    public function __construct(
        public Page $page,
        public array $kinds,
        public array $counts,
    ) {}
}
