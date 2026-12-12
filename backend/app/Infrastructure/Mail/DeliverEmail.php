<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Trabajo de la cola que intenta entregar un correo de la bandeja de salida (`email_deliveries`). Los reintentos y la espera
 * exponencial los gobierna la bandeja (estado, intentos, próximo intento), no la cola: por eso `tries = 1`. Si el intento falla y
 * quedan intentos, la bandeja despacha otro trabajo con retraso; `mail:retry-due` (cada minuto) recoge lo que se haya quedado.
 */
final class DeliverEmail implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $deliveryId) {}

    public function handle(EmailDeliveryStore $deliveries): void
    {
        $deliveries->attempt($this->deliveryId);
    }
}
