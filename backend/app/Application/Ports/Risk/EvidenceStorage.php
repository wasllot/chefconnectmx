<?php

declare(strict_types=1);

namespace App\Application\Ports\Risk;

use Throwable;

/**
 * Disco privado de la evidencia de reclamaciones (fotos/PDF). No tiene URL pública: los archivos solo salen por la API
 * autenticada, a las personas de la reclamación y al administrador. Las rutas las genera la aplicación.
 */
interface EvidenceStorage
{
    /** @throws Throwable si no se pudo guardar */
    public function put(string $path, string $data, string $contentType): void;

    /** Contenido del archivo, o `null` si no existe. */
    public function read(string $path): ?string;

    /** Borra el archivo; si no existe no hace nada. */
    public function remove(string $path): void;
}
