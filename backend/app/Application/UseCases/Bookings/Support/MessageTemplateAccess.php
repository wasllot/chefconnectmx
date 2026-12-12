<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings\Support;

use App\Application\Actor;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\UserRole;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Las plantillas de mensaje son del aliado (A-02): solo una cuenta con rol `ally` y perfil de aliado las ve y las edita (otro
 * rol → `forbidden`; sin perfil → `not_found`). Devuelve el id del perfil del aliado.
 */
final readonly class MessageTemplateAccess
{
    public function __construct(private AllyPanelReader $allies) {}

    /** @return Result<string> */
    public function allyIdOf(Actor $actor): Result
    {
        if ($actor->role !== UserRole::Ally) {
            return Result::fail(ErrorCode::Forbidden, 'Las plantillas de mensaje son del aliado');
        }
        $ally = $this->allies->findByUserId($actor->userId);

        return $ally === null
            ? Result::fail(ErrorCode::NotFound, 'Tu cuenta no tiene perfil de aliado')
            : Result::ok($ally->allyId);
    }
}
