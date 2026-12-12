<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\AllySummary;
use App\Domain\Shared\Result;

/**
 * `GET /panel/ally/summary`: de quién es el panel (nombre, tipo, estado y publicación), sin más lecturas. Lo usa la vista de solo
 * lectura del administrador (`?allyId=`) para su barra y su título; el aliado obtiene el suyo. Misma autorización que el resto del
 * panel (`AllyPanelAccess`).
 */
final readonly class GetAllySummary
{
    public function __construct(private AllyPanelAccess $access) {}

    /** @return Result<AllySummary> */
    public function execute(AllyPanelInput $input): Result
    {
        return $this->access->resolve($input->actor, $input->allyId);
    }
}
