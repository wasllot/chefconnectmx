<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;

/** El administrador ejecuta un reembolso pendiente (`ExecuteRefundInput` del TS). */
final readonly class ExecuteRefundInput
{
    public function __construct(
        public string $refundId,
        public Actor $actor,
    ) {}
}
