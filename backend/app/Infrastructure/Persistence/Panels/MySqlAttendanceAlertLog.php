<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Panels;

use App\Application\UseCases\Panels\Admin\AttendanceAlertLog;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/** `attendance_alerts` en MySQL: la llave primaria `(booking_id, starts_at)` y `INSERT IGNORE` hacen que solo un proceso aparte el aviso. */
final class MySqlAttendanceAlertLog implements AttendanceAlertLog
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function claim(string $bookingId, DateTimeImmutable $startsAt, DateTimeImmutable $now): bool
    {
        return $this->db->table('attendance_alerts')->insertOrIgnore([
            'booking_id' => $bookingId,
            'starts_at' => Sql::dateTime($startsAt),
            'alerted_at' => Sql::dateTime($now),
        ]) > 0;
    }
}
