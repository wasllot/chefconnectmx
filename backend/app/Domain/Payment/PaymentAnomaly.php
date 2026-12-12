<?php

declare(strict_types=1);

namespace App\Domain\Payment;

/** Situaciones que requieren revisión manual del administrador (hay dinero que no cuadra). */
enum PaymentAnomaly: string
{
    case ReferenceMismatch = 'reference_mismatch';
    case AmountMismatch = 'amount_mismatch';
    case BookingNotPayable = 'booking_not_payable';
    case DuplicatePayment = 'duplicate_payment';
}
