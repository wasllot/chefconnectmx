<?php

declare(strict_types=1);

namespace App\Application\UseCases\Support;

use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Los avisos son "mejor esfuerzo": un correo caído nunca debe revertir un cambio de estado
 * (equivale a `notifyBestEffort` de `use-cases/shared.ts`).
 */
final class BestEffort
{
    /**
     * Ejecuta `$work`; si lanza, registra el fallo (nivel `error`, como el TS) y NO relanza. Atrapa cualquier `Throwable`.
     * Úsalo para notificaciones: `BestEffort::run($logger, 'solicitud recibida', fn () => $notifier->requestReceived($view))`.
     *
     * @param  string  $name  Etiqueta del aviso para el registro.
     * @param  callable(): mixed  $work
     */
    public static function run(LoggerInterface $logger, string $name, callable $work): void
    {
        try {
            $work();
        } catch (Throwable $error) {
            $logger->error("No se pudo enviar el aviso \"{$name}\"", ['error' => $error->getMessage()]);
        }
    }
}
