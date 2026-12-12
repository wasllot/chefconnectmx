<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\ReadModels\BookingAlly;
use App\Application\ReadModels\BookingDiner;
use App\Application\ReadModels\BookingPackageRef;
use App\Application\ReadModels\BookingQueries;
use App\Application\ReadModels\BookingView;
use App\Application\ReadModels\BookingZoneRef;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * Lado de lectura de reservas (equivale a `postgres-booking-queries.ts`): la reserva con su comensal, aliado (y su cuenta),
 * paquete y zona en un solo JOIN; las selecciones de platillos de todas las filas se cargan en una sola consulta.
 */
final class MySqlBookingQueries implements BookingQueries
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function getViewById(string $id): ?BookingView
    {
        return $this->views($this->base()->where('b.id', $id))[0] ?? null;
    }

    public function getViewByFolio(string $folio): ?BookingView
    {
        return $this->views($this->base()->where('b.folio', $folio))[0] ?? null;
    }

    public function listForDiner(string $dinerId): array
    {
        return $this->views($this->base()->where('b.diner_id', $dinerId)->orderByDesc('b.created_at')->orderByDesc('b.id'));
    }

    public function listForAllyUser(string $allyUserId): array
    {
        return $this->views($this->base()->where('a.user_id', $allyUserId)->orderByDesc('b.starts_at')->orderByDesc('b.id'));
    }

    public function hasReview(string $bookingId): bool
    {
        return $this->db->table('reviews')->where('booking_id', $bookingId)->value('id') !== null;
    }

    public function listRecent(int $limit, ?BookingStatus $status = null): array
    {
        $query = $this->base();
        if ($status !== null) {
            $query->where('b.status', $status->value);
        }

        return $this->views($query->orderByDesc('b.created_at')->orderByDesc('b.id')->limit($limit));
    }

    private function base(): Builder
    {
        return $this->db->table('bookings as b')
            ->join('users as d', 'd.id', '=', 'b.diner_id')
            ->join('ally_profiles as a', 'a.id', '=', 'b.ally_id')
            ->join('users as au', 'au.id', '=', 'a.user_id')
            ->join('packages as p', 'p.id', '=', 'b.package_id')
            ->join('zones as z', 'z.id', '=', 'b.zone_id')
            ->select('b.*')
            ->addSelect([
                'd.full_name as diner_name',
                'd.email as diner_email',
                'd.phone as diner_phone',
                'd.locale as diner_locale',
                'a.slug as ally_slug',
                'a.display_name as ally_name',
                'a.type as ally_type',
                'a.user_id as ally_user_id',
                'au.email as ally_email',
                'au.locale as ally_locale',
                'p.name_es as package_name_es',
                'p.name_en as package_name_en',
                'z.slug as zone_slug',
                'z.name as zone_name',
            ]);
    }

    /**
     * @return list<BookingView>
     */
    private function views(Builder $query): array
    {
        $rows = [];
        foreach ($query->get() as $row) {
            $rows[] = $row;
        }
        $selections = BookingRowMapper::loadSelections($this->db, array_map(static fn (\stdClass $row): string => (string) $row->id, $rows));

        $views = [];
        foreach ($rows as $row) {
            $views[] = new BookingView(
                booking: BookingRowMapper::fromRow($row, $selections[(string) $row->id] ?? []),
                diner: new BookingDiner(
                    id: (string) $row->diner_id,
                    fullName: (string) $row->diner_name,
                    email: (string) $row->diner_email,
                    phone: (string) $row->diner_phone,
                    locale: Locale::from((string) $row->diner_locale),
                ),
                ally: new BookingAlly(
                    id: (string) $row->ally_id,
                    userId: (string) $row->ally_user_id,
                    displayName: (string) $row->ally_name,
                    slug: (string) $row->ally_slug,
                    type: AllyType::from((string) $row->ally_type),
                    email: (string) $row->ally_email,
                    locale: Locale::from((string) $row->ally_locale),
                ),
                package: new BookingPackageRef(
                    id: (string) $row->package_id,
                    name: new LocalizedText((string) $row->package_name_es, (string) $row->package_name_en),
                ),
                zone: new BookingZoneRef(
                    id: (string) $row->zone_id,
                    slug: (string) $row->zone_slug,
                    name: (string) $row->zone_name,
                ),
            );
        }

        return $views;
    }
}
