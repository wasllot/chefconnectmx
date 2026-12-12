<?php

declare(strict_types=1);

namespace App\Infrastructure\Risk;

use Illuminate\Container\Attributes\Config;
use RuntimeException;

/**
 * Huella de una CLABE: HMAC-SHA256 con una clave derivada de `APP_KEY` y una etiqueta propia. Sirve para comparar CLABEs (lista de
 * bloqueo, historial de cambios) sin guardarlas en claro; sin la clave no se puede recorrer el espacio de 18 dígitos para
 * revertirla. Si se rota `APP_KEY` hay que recalcular las huellas (igual que se recifran CURP, RFC y CLABE).
 */
final readonly class ClabeFingerprint
{
    public function __construct(
        #[Config('app.key')]
        private ?string $appKey,
    ) {}

    public function of(string $clabe): string
    {
        if ($this->appKey === null || $this->appKey === '') {
            throw new RuntimeException('APP_KEY está vacía: no se puede calcular la huella de la CLABE');
        }

        return hash_hmac('sha256', 'chefconnect:clabe-fingerprint:'.$clabe, $this->appKey);
    }
}
