<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

/** Bandeja de salida de correos (M-07): lo que la administración puede pedirle además de leerla. */
interface EmailOutbox
{
    /**
     * Vuelve a poner en la cola un correo FALLIDO (intentos a cero) y lo despacha. `false` si no existe o no estaba fallido.
     */
    public function requeueFailed(int $id): bool;
}
