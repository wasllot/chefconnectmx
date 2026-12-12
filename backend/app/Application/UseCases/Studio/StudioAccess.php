<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Actor;
use App\Application\Ports\AuditEntry;
use App\Application\Ports\Repositories;
use App\Application\Ports\StudioView;
use App\Application\UserRole;
use App\Domain\Ally\AllyStatus;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Base común de los casos de uso del panel (`ownStudio` y `unpublishIfIncomplete` de `ally-studio.ts`). */
final class StudioAccess
{
    /**
     * Solo el aliado dueño del perfil (aprobado, u oculto por el equipo) puede editarlo.
     *
     * @return Result<StudioView>
     */
    public static function own(Repositories $repositories, Actor $actor): Result
    {
        if ($actor->role !== UserRole::Ally) {
            return Result::fail(ErrorCode::Forbidden, 'Esta sección es para aliados');
        }
        $view = $repositories->studio->getByUserId($actor->userId);
        if ($view === null) {
            return Result::fail(ErrorCode::NotFound, 'No tienes un perfil de aliado');
        }
        if ($view->status !== AllyStatus::Approved && $view->status !== AllyStatus::Hidden) {
            return Result::fail(ErrorCode::Forbidden, 'Tu perfil aún no está aprobado');
        }

        return Result::ok($view);
    }

    /**
     * Si el perfil ya está publicado y un cambio lo deja incompleto (menos de 3 paquetes, sin zonas, sin horario…), se
     * despublica en el acto: nunca queda visible un perfil que no cumple los requisitos. Devuelve si se despublicó.
     * Se llama dentro de la misma transacción que hizo el cambio (lee la vista ya modificada).
     */
    public static function unpublishIfIncomplete(Repositories $repositories, Actor $actor, BusinessRules $rules): bool
    {
        $view = $repositories->studio->getByUserId($actor->userId);
        if ($view === null || $view->publishedAt === null || StudioReadinessEvaluator::evaluate($view, $rules)->ready) {
            return false;
        }
        $repositories->allies->setPublished($view->allyId, null);
        $repositories->audit->record(new AuditEntry(
            actorId: $actor->userId,
            action: 'ally.auto_unpublish',
            entity: 'ally',
            entityId: $view->allyId,
        ));

        return true;
    }
}
