<?php

declare(strict_types=1);

namespace App\Application\Ports;

interface ReviewRepository
{
    public function create(NewReview $review): void;

    public function existsForBooking(string $bookingId): bool;

    /** Oculta o vuelve a mostrar una reseña (moderación). `false` si no existe. */
    public function setVisible(string $reviewId, bool $visible): bool;
}
