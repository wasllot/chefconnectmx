<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contracargos y disputas de la pasarela (M-04).
 *
 * Un contracargo que no se pudo asociar a un pago conocido también se guarda (`booking_id`/`payment_id` en null): las anomalías
 * se registran, nunca se descartan. Mientras la disputa esté `open` o `submitted`, el pago al aliado de esa reserva no procede.
 *
 * `simulated_chargebacks` es solo de desarrollo y pruebas (pasarela simulada), como `simulated_payments`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('disputes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->nullable()->constrained('bookings');
            $table->foreignUuid('payment_id')->nullable()->constrained('payments');
            $table->string('provider', 32);
            $table->string('provider_dispute_id', 120);
            // Pago reclamado en la pasarela (aunque no lo conozcamos).
            $table->string('provider_payment_id', 120)->nullable();
            $table->string('status', 16);
            // Estado que reporta la pasarela (documentación pendiente, en revisión…), tal cual.
            $table->string('provider_status', 60)->nullable();
            $table->unsignedInteger('amount_cents');
            $table->char('currency', 3)->default('MXN');
            $table->string('reason', 120)->nullable();
            $table->dateTime('opened_at', 3);
            // Días corridos desde la apertura (o el plazo de la pasarela si es menor).
            $table->dateTime('deadline_at', 3);
            $table->dateTime('submitted_at', 3)->nullable();
            $table->dateTime('resolved_at', 3)->nullable();
            $table->text('resolution')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('raw');
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->unique(['provider', 'provider_dispute_id']);
            $table->index(['status', 'deadline_at']);
            $table->index('booking_id');
        });
        DB::statement("ALTER TABLE disputes ADD CONSTRAINT disputes_status_check CHECK (status IN ('open', 'submitted', 'won', 'lost'))");

        Schema::create('simulated_chargebacks', function (Blueprint $table): void {
            $table->string('provider_chargeback_id', 120)->primary();
            $table->string('provider_payment_id', 120)->index();
            $table->unsignedInteger('amount_cents');
            $table->string('reason', 120)->nullable();
            $table->dateTime('created_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulated_chargebacks');
        Schema::dropIfExists('disputes');
    }
};
