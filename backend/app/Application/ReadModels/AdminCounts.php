<?php

declare(strict_types=1);

namespace App\Application\ReadModels;

/** Contadores del tablero de administración. */
final readonly class AdminCounts
{
    public function __construct(
        public int $pendingApplications,
        public int $pendingRefunds,
        public int $openClaims,
        public int $paymentAnomalies,
        public int $duePayoutBookings,
    ) {}
}
