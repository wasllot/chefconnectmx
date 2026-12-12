<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\UseCases\Bookings\CompleteFinishedBookings;
use Illuminate\Console\Command;

/**
 * `php artisan bookings:complete-finished` — marca como concluidas las reservas cuyo servicio ya terminó e invita al comensal a
 * reseñar. Lo corre el planificador cada 5 minutos (`routes/console.php`); es idempotente.
 */
final class CompleteFinishedBookingsCommand extends Command
{
    protected $signature = 'bookings:complete-finished';

    protected $description = 'Concluye las reservas cuyo servicio ya terminó e invita a reseñar';

    public function handle(CompleteFinishedBookings $completeFinishedBookings): int
    {
        $result = $completeFinishedBookings->execute();
        $this->components->info("Reservas concluidas: {$result['completed']}");

        return self::SUCCESS;
    }
}
