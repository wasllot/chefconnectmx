<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recordatorios enviados por tramo (A-04): uno por reserva, tramo (horas antes) y fecha de inicio. La llave primaria hace
 * idempotente el envío aunque dos procesos corran a la vez (`INSERT IGNORE`); al reprogramar cambia `starts_at` y los tramos
 * vuelven a correr para la nueva fecha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_reminders', function (Blueprint $table): void {
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->unsignedSmallInteger('hours_before');
            $table->dateTime('starts_at', 3);
            $table->dateTime('sent_at', 3);
            $table->primary(['booking_id', 'hours_before', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_reminders');
    }
};
