<?php

declare(strict_types=1);

namespace App\Application\Ports;

interface PayoutRepository
{
    /**
     * Registra el pago y las reservas que cubre (cada reserva solo puede liquidarse una vez: la restricción única
     * de la base lo garantiza y el intento repetido lanza una excepción de base de datos).
     */
    public function create(NewPayout $payout): void;
}
