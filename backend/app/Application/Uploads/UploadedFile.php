<?php

declare(strict_types=1);

namespace App\Application\Uploads;

/** Archivo subido por el usuario, aún sin validar. `data` es el contenido binario completo. */
final readonly class UploadedFile
{
    /**
     * @param  string  $contentType  Lo que declara el navegador: no es de fiar (ver `UploadValidator`).
     * @param  string  $data  Contenido binario (una cadena de bytes de PHP).
     */
    public function __construct(
        public string $fileName,
        public string $contentType,
        public string $data,
    ) {}
}
