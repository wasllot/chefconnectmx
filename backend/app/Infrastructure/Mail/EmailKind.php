<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

/**
 * Tipo de un correo para la bandeja de salida (M-07), deducido en la capa de transporte SIN cambiar los notificadores: es el método
 * del puerto de avisos que lo mandó (`EmailBookingNotifier::paymentConfirmed` → `booking.paymentConfirmed`). Así cualquier aviso
 * nuevo de un `Email*Notifier` de este espacio de nombres queda tipificado solo. Si no se reconoce, `other`.
 */
final class EmailKind
{
    public const OTHER = 'other';

    private const MAX_LENGTH = 80;

    /** Frames de la pila que se revisan (el notificador está a pocos niveles de `Mailer::send`). */
    private const STACK_DEPTH = 16;

    public static function fromCallStack(): string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, self::STACK_DEPTH) as $frame) {
            $class = $frame['class'] ?? null;
            if ($class === null || ! str_starts_with($class, __NAMESPACE__.'\\') || ! str_ends_with($class, 'Notifier')) {
                continue;
            }
            // Solo cuenta un método del puerto que implementa (no los ayudantes privados como `send`).
            foreach (class_implements($class) ?: [] as $interface) {
                if (method_exists($interface, $frame['function'])) {
                    return mb_substr(self::area($class).'.'.$frame['function'], 0, self::MAX_LENGTH);
                }
            }
        }

        return self::OTHER;
    }

    /** `App\Infrastructure\Mail\EmailBookingNotifier` → `booking`. */
    private static function area(string $class): string
    {
        $short = substr($class, (int) strrpos($class, '\\') + 1);
        $name = (string) preg_replace(['/^Email/', '/Notifier$/'], '', $short);

        return $name === '' ? 'mail' : lcfirst($name);
    }
}
