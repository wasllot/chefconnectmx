<?php

declare(strict_types=1);

namespace App\Domain\Booking;

/**
 * Motivos tipificados de rechazo de una solicitud (A-02). El motivo se guarda como `"<código>: <texto>"` (acuerdo 1 de
 * docs/API-PANELS.md); las plantillas de mensaje del aliado pueden traer un código sugerido.
 */
enum RejectionCode: string
{
    case Unavailable = 'unavailable';
    case Location = 'location';
    case Guests = 'guests';
    case Menu = 'menu';
    case LeadTime = 'lead_time';
    case Other = 'other';

    /**
     * El mensaje libre de un motivo guardado (`"<código>: <texto>"` → texto; un motivo libre de antes se devuelve tal cual).
     * `null` si no hay texto.
     */
    public static function messageOf(?string $stored): ?string
    {
        $stored = trim($stored ?? '');
        if ($stored === '') {
            return null;
        }
        if (preg_match('/^([a-z_]+)(?::\s*(.*))?$/s', $stored, $match) === 1 && self::tryFrom($match[1]) !== null) {
            $text = trim($match[2] ?? '');

            return $text === '' ? null : $text;
        }

        return $stored;
    }
}
