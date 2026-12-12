<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

/*
 * Planificador. En Plesk se dispara con UNA tarea programada que corre `php artisan schedule:run` cada minuto
 * (ver docs/DEPLOY-PLESK.md); aquí se declara qué corre y con qué frecuencia.
 */

// Cola de correos: procesa lo pendiente y termina (en un hosting compartido no hay procesos residentes).
Schedule::command('queue:work --stop-when-empty --max-time=50 --tries=3')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->runInBackground();

// Bandeja de salida (M-07): reintenta los correos cuyo siguiente intento ya llegó (si un trabajo de la cola se perdió).
Schedule::command('mail:retry-due')->everyMinute()->withoutOverlapping(5);

// Poda los tokens de acceso vencidos.
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Reservas (RF-08, RF-10, RF-18): vence solicitudes sin respuesta y aceptaciones sin pago, concluye los servicios terminados y
// manda los recordatorios de 24 h. Cada tarea es idempotente; `withoutOverlapping` evita dos corridas a la vez si una se alarga.
Schedule::command('bookings:expire-overdue')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('bookings:complete-finished')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('bookings:send-reminders')->everyFiveMinutes()->withoutOverlapping();
// Asistencia sin confirmar a `attendanceAlertHours` del evento: un correo al equipo por reserva (la cola de trabajo la muestra siempre).
Schedule::command('bookings:alert-unconfirmed-attendance')->everyFiveMinutes()->withoutOverlapping();
