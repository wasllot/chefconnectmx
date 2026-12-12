<?php

declare(strict_types=1);

namespace App\Domain\Risk;

/**
 * Estado de un contracargo/disputa (M-04).
 *
 * `open` → (se envió la evidencia) `submitted` → `won` | `lost`. También se puede resolver directo desde `open` (la pasarela a
 * veces decide sin pedir documentos). Mientras esté `open` o `submitted`, el pago al aliado de esa reserva queda retenido.
 */
enum DisputeStatus: string
{
    case Open = 'open';
    case Submitted = 'submitted';
    case Won = 'won';
    case Lost = 'lost';

    /** ¿Sigue en curso (retiene el pago al aliado)? */
    public function isActive(): bool
    {
        return $this === self::Open || $this === self::Submitted;
    }

    /** ¿Se puede pasar de este estado a `$next`? */
    public function canMoveTo(self $next): bool
    {
        return match ($this) {
            self::Open => $next !== self::Open,
            self::Submitted => $next === self::Won || $next === self::Lost,
            self::Won, self::Lost => false,
        };
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Open, self::Submitted];
    }
}
