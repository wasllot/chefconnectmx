<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings\Support;

use App\Application\Actor;
use App\Application\ReadModels\BookingView;
use App\Application\UserRole;

/** Quién puede actuar sobre una reserva (`canActAsAlly`/`canActAsDiner` de `use-cases/shared.ts`). */
final class BookingAccess
{
    /** ¿Puede este actor actuar como el aliado de la reserva? (el aliado dueño o un administrador) */
    public static function canActAsAlly(Actor $actor, BookingView $view): bool
    {
        return $actor->isAdmin() || ($actor->role === UserRole::Ally && $actor->userId === $view->ally->userId);
    }

    /** ¿Puede este actor actuar como el comensal de la reserva? (el comensal dueño o un administrador) */
    public static function canActAsDiner(Actor $actor, BookingView $view): bool
    {
        return $actor->isAdmin() || $actor->userId === $view->diner->id;
    }

    /** ¿Es parte de la reserva (su comensal o su aliado) o administrador? Solo ellos pueden verla. */
    public static function canView(Actor $actor, BookingView $view): bool
    {
        return $actor->isAdmin() || $actor->userId === $view->diner->id || $actor->userId === $view->ally->userId;
    }
}
