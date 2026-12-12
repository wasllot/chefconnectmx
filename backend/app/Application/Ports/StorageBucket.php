<?php

declare(strict_types=1);

namespace App\Application\Ports;

/** Los dos "cubos" de archivos del sistema. */
enum StorageBucket: string
{
    /** Privado: INE, comprobante de domicilio, CV… Solo el administrador los descarga, por la API autenticada. */
    case AllyDocuments = 'ally-documents';
    /** Público: fotos del perfil, de platillos y de paquetes. */
    case AllyMedia = 'ally-media';

    /** ¿Sus archivos se sirven sin autenticación? */
    public function isPublic(): bool
    {
        return $this === self::AllyMedia;
    }
}
