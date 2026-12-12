<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\ReadModels\AllyAvailabilityProfile;
use App\Application\ReadModels\AllyAvailabilityReader;
use App\Domain\Ally\AllyStatus;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Catalog\AvailabilityProfile;
use App\Domain\Catalog\WeeklyWindow;
use Illuminate\Database\ConnectionInterface;

/** Horario público del aliado (ventanas, bloqueos, tope semanal) desde `ally_profiles`, `availability_windows` y `availability_blocks`. */
final class MySqlAllyAvailabilityReader implements AllyAvailabilityReader
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function find(string $allyId): ?AllyAvailabilityProfile
    {
        $ally = $this->db->table('ally_profiles')
            ->select(['id', 'status', 'published_at', 'max_events_per_week'])
            ->where('id', $allyId)
            ->first();
        if ($ally === null) {
            return null;
        }

        $windows = [];
        $rows = $this->db->table('availability_windows')
            ->where('ally_id', $allyId)
            ->orderBy('iso_weekday')
            ->orderBy('start_time')
            ->get();
        foreach ($rows as $row) {
            $start = AvailabilityPolicy::parseTimeOfDay((string) $row->start_time);
            $end = AvailabilityPolicy::parseTimeOfDay((string) $row->end_time);
            if ($start !== null && $end !== null) {
                $windows[] = new WeeklyWindow((int) $row->iso_weekday, $start, $end);
            }
        }

        $blocked = [];
        foreach ($this->db->table('availability_blocks')->where('ally_id', $allyId)->orderBy('blocked_on')->pluck('blocked_on') as $date) {
            $blocked[] = substr((string) $date, 0, 10);
        }

        return new AllyAvailabilityProfile(
            allyId: (string) $ally->id,
            status: AllyStatus::from((string) $ally->status),
            published: $ally->published_at !== null,
            availability: new AvailabilityProfile($windows, $blocked, (int) $ally->max_events_per_week),
        );
    }
}
