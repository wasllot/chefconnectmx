<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewReview;
use App\Application\Ports\ReviewRepository;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/** Reseñas de los comensales (una por reserva: lo garantiza la llave única `reviews.booking_id`). */
final class MySqlReviewRepository implements ReviewRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
        private readonly IdGenerator $ids,
    ) {}

    public function create(NewReview $review): void
    {
        $this->db->table('reviews')->insert([
            'id' => $this->ids->uuid(),
            'booking_id' => $review->bookingId,
            'ally_id' => $review->allyId,
            'reviewer_id' => $review->reviewerId,
            'rating' => $review->rating,
            'comment' => $review->comment,
            'visible' => true,
            'created_at' => Sql::dateTime($this->clock->now()),
        ]);
    }

    public function existsForBooking(string $bookingId): bool
    {
        return $this->db->table('reviews')->where('booking_id', $bookingId)->exists();
    }

    public function setVisible(string $reviewId, bool $visible): bool
    {
        $updated = $this->db->table('reviews')->where('id', $reviewId)->update(['visible' => $visible]);

        // MySQL cuenta filas CAMBIADAS, no encontradas: ocultar una reseña ya oculta devuelve 0 y aun así existe.
        return $updated > 0 || $this->db->table('reviews')->where('id', $reviewId)->exists();
    }
}
