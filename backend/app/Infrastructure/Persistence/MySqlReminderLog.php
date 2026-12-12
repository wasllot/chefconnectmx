<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\ReminderLog;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * `booking_reminders` en MySQL: la llave primaria `(booking_id, hours_before, starts_at)` y `INSERT IGNORE` hacen que solo un
 * proceso aparte cada tramo. `bookings.reminder_sent_at` se actualiza aparte, sin tocar `version`: es informativo y no forma
 * parte de las reglas del agregado (una transición posterior, que lee la fila con candado, la conserva).
 */
final class MySqlReminderLog implements ReminderLog
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function claim(string $bookingId, int $hoursBefore, DateTimeImmutable $startsAt, DateTimeImmutable $now): bool
    {
        $inserted = $this->db->table('booking_reminders')->insertOrIgnore([
            'booking_id' => $bookingId,
            'hours_before' => $hoursBefore,
            'starts_at' => Sql::dateTime($startsAt),
            'sent_at' => Sql::dateTime($now),
        ]);
        if ($inserted === 0) {
            return false;
        }
        $this->db->table('bookings')->where('id', $bookingId)->update(['reminder_sent_at' => Sql::dateTime($now)]);

        return true;
    }

    public function sentTranches(string $bookingId, DateTimeImmutable $startsAt): array
    {
        $hours = [];
        $rows = $this->db->table('booking_reminders')
            ->where('booking_id', $bookingId)
            ->where('starts_at', Sql::dateTime($startsAt))
            ->orderByDesc('hours_before')
            ->pluck('hours_before');
        foreach ($rows as $value) {
            $hours[] = (int) $value;
        }

        return $hours;
    }
}
