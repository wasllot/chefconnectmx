<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\ReadModels\Panels\AdminPanelReader;
use App\Application\ReadModels\Panels\BookingTimeline;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** `GET /panel/admin/bookings/{folio}/timeline`: la historia completa de una reserva para soporte. Solo el administrador. */
final readonly class GetBookingTimeline
{
    public function __construct(private AdminPanelReader $panel) {}

    /** @return Result<BookingTimeline> */
    public function execute(BookingTimelineInput $input): Result
    {
        $allowed = $input->actor->requireAdmin();
        if ($allowed->isErr()) {
            return $allowed;
        }
        $timeline = $this->panel->timeline($input->reference);

        return $timeline === null ? Result::fail(ErrorCode::NotFound, 'La reserva no existe') : Result::ok($timeline);
    }
}
