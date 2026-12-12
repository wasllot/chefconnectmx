<?php

declare(strict_types=1);

namespace App\Application\ReadModels\Panels;

use DateTimeImmutable;

/** Reserva confirmada (pagada) cuyo aliado aún no confirma su asistencia, con lo necesario para contactarlo. */
final readonly class UnconfirmedAttendance
{
    public function __construct(
        public string $bookingId,
        public string $folio,
        public string $allyId,
        public string $allyName,
        public string $allyEmail,
        public string $allyPhone,
        public string $dinerName,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
    ) {}
}
