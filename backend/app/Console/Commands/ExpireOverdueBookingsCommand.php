<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\UseCases\Bookings\ExpireOverdueBookings;
use Illuminate\Console\Command;

/**
 * `php artisan bookings:expire-overdue` — cierra sin cobro las solicitudes que el aliado no respondió y las aceptaciones que el
 * comensal no pagó a tiempo, y libera la fecha (RF-08, RF-10). Lo corre el planificador cada 5 minutos (`routes/console.php`);
 * es idempotente.
 */
final class ExpireOverdueBookingsCommand extends Command
{
    protected $signature = 'bookings:expire-overdue';

    protected $description = 'Vence las solicitudes sin respuesta y las aceptaciones sin pago (libera la fecha del aliado)';

    public function handle(ExpireOverdueBookings $expireOverdueBookings): int
    {
        $result = $expireOverdueBookings->execute();
        $this->components->info("Reservas vencidas: {$result['expired']}");

        return self::SUCCESS;
    }
}
