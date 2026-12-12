<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\AllyBookingItem;
use App\Application\ReadModels\Panels\AllySummary;

/** Pantalla "Hoy" del aliado. */
final readonly class AllyToday
{
    /**
     * @param  list<AllyBookingItem>  $pending  Solicitudes con plazo vigente, por plazo ascendente.
     * @param  list<AllyBookingItem>  $awaitingPayment  Aceptadas, por plazo de pago ascendente.
     * @param  list<AllyBookingItem>  $upcoming  Confirmadas de los próximos días, por inicio.
     * @param  list<string>  $tasks  Claves de tareas (`PublishIssue`, `invalid_packages`, `publish`, `hidden`).
     */
    public function __construct(
        public AllySummary $ally,
        public array $pending,
        public array $awaitingPayment,
        public array $upcoming,
        public array $tasks,
    ) {}
}
