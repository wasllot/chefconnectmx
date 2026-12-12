<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avisos al equipo de «asistencia sin confirmar» (A-04): uno por reserva y fecha de inicio. La llave primaria hace idempotente el
 * correo aunque dos procesos corran a la vez (`INSERT IGNORE`); al reprogramar cambia `starts_at` y el aviso vuelve a correr para la
 * nueva fecha. La cola de trabajo no depende de esta tabla (se calcula con la reserva); solo evita repetir el correo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_alerts', function (Blueprint $table): void {
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->dateTime('starts_at', 3);
            $table->dateTime('alerted_at', 3);
            $table->primary(['booking_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_alerts');
    }
};
