<?php

declare(strict_types=1);

namespace App\Application\UseCases\Disputes;

use App\Application\Actor;
use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Risk\DisputeFilters;
use App\Application\ReadModels\Risk\DisputeReader;
use App\Domain\Shared\Result;

/** Pantalla «Contracargos» del administrador: tabla filtrable (lo más urgente primero) y resumen. */
final readonly class ListDisputes
{
    public function __construct(
        private DisputeReader $disputes,
        private Clock $clock,
    ) {}

    /** @return Result<DisputeList> */
    public function execute(Actor $actor, DisputeFilters $filters, PageRequest $page): Result
    {
        $admin = $actor->requireAdmin();
        if ($admin->isErr()) {
            return $admin;
        }
        $now = $this->clock->now();

        return Result::ok(new DisputeList($this->disputes->page($filters, $page, $now), $this->disputes->summary($now)));
    }
}
