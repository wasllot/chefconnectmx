<?php

declare(strict_types=1);

namespace App\Application\UseCases\Reviews;

use App\Application\Ports\NewReview;
use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use App\Domain\Review\ReviewPolicy;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** El comensal califica (1 a 5, comentario opcional) una reserva concluida, una sola vez (RF-14). */
final readonly class SubmitReview
{
    /** Largo máximo del comentario. */
    private const MAX_COMMENT = 1000;

    public function __construct(private UnitOfWork $uow) {}

    /** @return Result<null> */
    public function execute(SubmitReviewInput $input): Result
    {
        $rating = ReviewPolicy::parseRating($input->rating);
        if ($rating->isErr()) {
            return $rating;
        }

        return $this->uow->run(static function (Repositories $r) use ($input, $rating): Result {
            $booking = $r->bookings->findById($input->bookingId);
            if ($booking === null) {
                return Result::fail(ErrorCode::NotFound, 'La reserva no existe');
            }

            $alreadyReviewed = $r->reviews->existsForBooking($booking->id());
            $allowed = ReviewPolicy::canReview($booking, $input->actor->userId, $alreadyReviewed);
            if ($allowed->isErr()) {
                return $allowed;
            }

            $comment = $input->comment === null ? '' : Text::trim($input->comment);
            $r->reviews->create(new NewReview(
                bookingId: $booking->id(),
                allyId: $booking->props->allyId,
                reviewerId: $input->actor->userId,
                rating: $rating->value(),
                comment: $comment === '' ? null : mb_substr($comment, 0, self::MAX_COMMENT),
            ));

            return Result::ok(null);
        });
    }
}
