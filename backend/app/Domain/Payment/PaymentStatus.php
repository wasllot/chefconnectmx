<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/** Estado de un pago según la pasarela, ya traducido a nuestro vocabulario. */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';
    case Refunded = 'refunded';
    case ChargedBack = 'charged_back';
}
