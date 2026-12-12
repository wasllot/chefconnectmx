<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Encryption\Encrypter;
use Psr\Log\LoggerInterface;

/**
 * Cifra y descifra los datos sensibles del aliado (CURP, RFC y CLABE de `ally_private_details`) con la llave de la aplicación
 * (`APP_KEY`). Solo lo usan los adaptadores de persistencia que leen o escriben esa tabla: el resto del sistema siempre ve el
 * dato en claro.
 *
 * Si un valor guardado no se puede descifrar (otra `APP_KEY`, dato corrupto o guardado sin cifrar) se registra un error y se
 * devuelve `null`: la pantalla muestra el dato como faltante en lugar de romperse.
 */
final class SensitiveDataCipher
{
    public function __construct(
        private readonly Encrypter $encrypter,
        private readonly LoggerInterface $logger,
    ) {}

    public function encrypt(string $plain): string
    {
        return $this->encrypter->encryptString($plain);
    }

    public function encryptOrNull(?string $plain): ?string
    {
        return $plain === null ? null : $this->encrypt($plain);
    }

    /**
     * @param  string  $field  Nombre del dato (`curp`, `rfc`, `clabe`) para el registro; nunca se registra el valor.
     * @param  array<string, mixed>  $context  Identificadores para encontrar la fila (p. ej. `['allyId' => …]`).
     */
    public function decrypt(mixed $stored, string $field, array $context = []): ?string
    {
        if ($stored === null || $stored === '') {
            return null;
        }
        try {
            return $this->encrypter->decryptString((string) $stored);
        } catch (DecryptException $error) {
            $this->logger->error("No se pudo descifrar el dato sensible {$field} del aliado (¿cambió APP_KEY?)", $context + [
                'field' => $field,
                'reason' => $error->getMessage(),
            ]);

            return null;
        }
    }
}
