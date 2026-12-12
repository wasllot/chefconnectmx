<?php

declare(strict_types=1);

namespace App\Domain\Ally;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** Estatus del aliado en la comunidad y sus transiciones permitidas. */
enum AllyStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Hidden = 'hidden';
    case Removed = 'removed';

    /**
     * Estatus a los que se puede pasar desde este.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Pending => [self::Approved, self::Rejected],
            self::Approved => [self::Hidden, self::Removed],
            self::Hidden => [self::Approved, self::Removed],
            self::Rejected => [self::Pending], // puede volver a aplicar
            self::Removed => [], // baja definitiva (segundo aviso por contratación externa)
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->transitions(), true);
    }

    /**
     * Valida el cambio de estatus (`transitionAllyStatus` del TS): devuelve el nuevo estatus o `invalid_transition`.
     *
     * @return Result<AllyStatus>
     */
    public function transitionTo(self $next): Result
    {
        return $this->canTransitionTo($next)
            ? Result::ok($next)
            : Result::fail(
                ErrorCode::InvalidTransition,
                "Un aliado {$this->value} no puede pasar a {$next->value}",
                ['from' => $this->value, 'to' => $next->value],
            );
    }

    /** Un aliado aparece en el catálogo y recibe solicitudes solo si está aprobado. */
    public function isBookable(): bool
    {
        return $this === self::Approved;
    }
}
