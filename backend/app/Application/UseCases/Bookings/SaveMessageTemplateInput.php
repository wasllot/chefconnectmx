<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;
use App\Domain\Booking\RejectionCode;

/** Crear (`templateId` null) o editar una plantilla de mensaje del aliado (A-02). */
final readonly class SaveMessageTemplateInput
{
    public function __construct(
        public Actor $actor,
        public ?string $templateId,
        public string $name,
        public ?RejectionCode $reasonCode,
        public string $bodyEs,
        public string $bodyEn,
    ) {}
}
