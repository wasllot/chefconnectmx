<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Infrastructure\Mail\EmailDeliveryStore;
use Illuminate\Console\Command;

/**
 * `php artisan mail:retry-due` — intenta los correos de la bandeja de salida cuyo siguiente intento ya llegó (red de seguridad por
 * si un trabajo de la cola se perdió o un proceso murió a mitad de un envío). Lo corre el planificador cada minuto; es idempotente:
 * un correo que otro proceso está enviando (candado vigente) no se toca.
 */
final class RetryDueEmailsCommand extends Command
{
    protected $signature = 'mail:retry-due';

    protected $description = 'Reintenta los correos pendientes de la bandeja de salida cuyo turno ya llegó';

    public function handle(EmailDeliveryStore $deliveries): int
    {
        $this->components->info('Correos revisados: '.$deliveries->retryDue());

        return self::SUCCESS;
    }
}
