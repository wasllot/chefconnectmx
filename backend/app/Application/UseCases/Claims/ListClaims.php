<?php

declare(strict_types=1);

namespace App\Application\UseCases\Claims;

use App\Application\Actor;
use App\Application\Ports\ClaimStatus;
use App\Application\ReadModels\Risk\ClaimDetail;
use App\Application\ReadModels\Risk\ClaimReader;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Reclamaciones completas que puede ver quien pregunta (M-03): el administrador, todas; el comensal, las suyas; el aliado, las de
 * sus reservas. Filtros opcionales por estado y por reserva.
 */
final readonly class ListClaims
{
    /** Reclamaciones por consulta (las más recientes). */
    private const LIMIT = 200;

    public function __construct(private ClaimReader $claims) {}

    /** @return Result<list<ClaimDetail>> */
    public function execute(Actor $actor, ?ClaimStatus $status = null, ?string $bookingId = null): Result
    {
        $scope = ClaimAccess::scope($actor);
        if ($scope === null) {
            return Result::fail(ErrorCode::Forbidden, 'No tienes reclamaciones que ver');
        }
        [$dinerId, $allyUserId] = $scope;

        return Result::ok($this->claims->list($dinerId, $allyUserId, $status, $bookingId, self::LIMIT));
    }
}
