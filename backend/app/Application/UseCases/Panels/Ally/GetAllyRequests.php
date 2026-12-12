<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Ports\Clock;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\Result;

/**
 * `GET /panel/ally/requests`: bandeja de solicitudes del aliado (A-02) con el detalle completo antes de aceptar (alergias,
 * dirección, platillos elegidos, notas) y su check-in. Mismos grupos que «Hoy» (`AllyInbox`) más el historial.
 */
final readonly class GetAllyRequests
{
    /** Reservas del historial que se muestran. */
    public const HISTORY_LIMIT = 100;

    public function __construct(
        private AllyPanelAccess $access,
        private AllyPanelReader $panel,
        private BusinessRules $rules,
        private Clock $clock,
    ) {}

    /** @return Result<AllyRequests> */
    public function execute(AllyPanelInput $input): Result
    {
        $resolved = $this->access->resolve($input->actor, $input->allyId);
        if ($resolved->isErr()) {
            return $resolved;
        }
        $allyId = $resolved->value()->allyId;

        $inbox = AllyInbox::load($this->panel, $allyId, $this->clock->now(), $this->rules);
        $history = $this->panel->bookingHistory($allyId, $inbox->ids(), self::HISTORY_LIMIT);

        return Result::ok(new AllyRequests($inbox->pending, $inbox->awaitingPayment, $inbox->upcoming, $history));
    }
}
