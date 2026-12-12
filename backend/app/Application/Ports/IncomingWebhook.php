<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Notificación de la pasarela tal como llegó (encabezados, query y cuerpo crudos, sin interpretar). */
final readonly class IncomingWebhook
{
    /**
     * @param  array<string, string>  $headers  Nombres de encabezado en minúsculas (`x-signature`, `x-request-id`); un encabezado ausente no aparece.
     * @param  array<string, string>  $query  Parámetros de la URL; uno ausente no aparece.
     * @param  mixed  $body  Cuerpo JSON ya decodificado (`null` si no era JSON).
     */
    public function __construct(
        public array $headers,
        public array $query,
        public mixed $body,
    ) {}
}
