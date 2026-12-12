<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Garantiza que cada evento externo (webhook) se procese una sola vez. */
interface WebhookEventRepository
{
    /**
     * `true` si el evento es nuevo; `false` si ya se había registrado. Atómico: dos llamadas simultáneas con la misma
     * llave nunca devuelven `true` las dos (`insertOrIgnore` y revisar filas afectadas).
     */
    public function registerOnce(string $provider, string $eventKey): bool;
}
