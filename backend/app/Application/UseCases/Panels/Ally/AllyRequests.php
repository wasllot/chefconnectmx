<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\AllyBookingItem;

/** Bandeja de solicitudes del aliado (A-02), con el detalle completo de cada reserva. */
final readonly class AllyRequests
{
    /**
     * @param  list<AllyBookingItem>  $pending
     * @param  list<AllyBookingItem>  $awaitingPayment
     * @param  list<AllyBookingItem>  $upcoming
     * @param  list<AllyBookingItem>  $history  Lo demás, por inicio descendente.
     */
    public function __construct(
        public array $pending,
        public array $awaitingPayment,
        public array $upcoming,
        public array $history,
    ) {}
}
