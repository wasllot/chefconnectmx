<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Shared\InvariantError;
use Throwable;

/**
 * Almacenamiento de archivos (discos de Laravel).
 *  - `StorageBucket::AllyDocuments`: privado (INE, comprobante de domicilio, CV…). No tiene URL: el administrador los
 *    descarga con `read()` a través de la API autenticada.
 *  - `StorageBucket::AllyMedia`: público (fotos del perfil, de platillos y de paquetes).
 *
 * Los fallos de E/S se lanzan como excepciones (los casos de uso las traducen a `upload_failed`).
 */
interface FileStorage
{
    /**
     * Guarda el contenido binario `$data` en `$file` (reemplaza si ya existe).
     *
     * @throws Throwable si no se pudo guardar
     */
    public function upload(StoredFile $file, string $data, string $contentType): void;

    /**
     * URL pública permanente del archivo. Solo existe para el bucket público; pedirla de un archivo privado es un bug.
     *
     * @throws InvariantError si el bucket es privado (`AllyDocuments`)
     */
    public function urlFor(StoredFile $file): string;

    /**
     * Contenido binario del archivo, o `null` si no existe (el administrador descarga así los documentos privados).
     *
     * @throws Throwable ante un fallo de E/S distinto de "no existe"
     */
    public function read(StoredFile $file): ?string;

    /** Borra el archivo; si no existe no hace nada. */
    public function remove(StoredFile $file): void;
}
