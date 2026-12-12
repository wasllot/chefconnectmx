<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Actor;
use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\ReadModels\Panels\AllySummary;
use App\Application\UserRole;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * Quién puede ver el panel de qué aliado:
 *
 * - el aliado (rol `ally`) ve el suyo; si manda el `allyId` de otro → `forbidden`; sin perfil → `not_found`;
 * - el administrador ve el de cualquiera con `allyId` (sin él, el suyo propio si lo tuviera; si no, `not_found`);
 * - cualquier otro rol → `forbidden`.
 */
final readonly class AllyPanelAccess
{
    public function __construct(private AllyPanelReader $panel) {}

    /** @return Result<AllySummary> */
    public function resolve(Actor $actor, ?string $allyId): Result
    {
        if ($actor->isAdmin()) {
            $ally = $allyId === null ? $this->panel->findByUserId($actor->userId) : $this->panel->findById($allyId);

            return $ally === null ? Result::fail(ErrorCode::NotFound, 'El aliado no existe') : Result::ok($ally);
        }
        if ($actor->role !== UserRole::Ally) {
            return Result::fail(ErrorCode::Forbidden, 'Esta sección es para aliados');
        }

        $own = $this->panel->findByUserId($actor->userId);
        if ($own === null) {
            return Result::fail(ErrorCode::NotFound, 'Tu cuenta no tiene perfil de aliado');
        }
        if ($allyId !== null && $allyId !== $own->allyId) {
            return Result::fail(ErrorCode::Forbidden, 'Solo puedes ver tu propio panel');
        }

        return Result::ok($own);
    }
}
