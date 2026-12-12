<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\UseCases\Bookings\SendEventReminders;
use Illuminate\Console\Command;

/**
 * `php artisan bookings:send-reminders` — envía el recordatorio de 24 horas antes del servicio (RF-18), una sola vez por reserva.
 * Lo corre el planificador cada 5 minutos (`routes/console.php`); es idempotente.
 */
final class SendEventRemindersCommand extends Command
{
    protected $signature = 'bookings:send-reminders';

    protected $description = 'Envía los recordatorios de las reservas que empiezan en las próximas 24 horas';

    public function handle(SendEventReminders $sendEventReminders): int
    {
        $result = $sendEventReminders->execute();
        $this->components->info("Recordatorios enviados: {$result['sent']}");

        return self::SUCCESS;
    }
}
