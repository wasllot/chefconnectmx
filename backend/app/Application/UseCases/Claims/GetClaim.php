<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Actor;
use App\Application\ReadModels\Risk\ClaimDetail;
use App\Application\ReadModels\Risk\ClaimReader;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Una reclamación completa, si quien pregunta puede verla (si no, `not_found`). */
final readonly class GetClaim
{
    public function __construct(private ClaimReader $claims) {}

    /** @return Result<ClaimDetail> */
    public function execute(Actor $actor, string $claimId): Result
    {
        $claim = $this->claims->find($claimId);
        if ($claim === null || ! ClaimAccess::canSee($actor, $claim->dinerId, $claim->allyUserId)) {
            return Result::fail(ErrorCode::NotFound, 'La reclamación no existe');
        }

        return Result::ok($claim);
    }
}
