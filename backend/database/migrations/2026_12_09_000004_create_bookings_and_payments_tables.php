<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reservas, selección de platillos, pagos y liquidaciones a aliados.
 *
 * Importante: PostgreSQL impedía dos eventos apartados empalmados para un mismo aliado con una restricción de exclusión
 * (`bookings_ally_no_overlap`). MySQL no la tiene. La garantía ahora es `MySqlBookingRepository`: dentro de la transacción toma el
 * candado de la fila del aliado (`ally_profiles … FOR UPDATE`) y revisa el empalme antes de escribir. El índice
 * `bookings_ally_held_idx` hace barata esa revisión.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('folio', 32)->unique();
            $table->foreignUuid('diner_id')->constrained('users');
            $table->foreignUuid('ally_id')->constrained('ally_profiles');
            $table->foreignUuid('package_id')->constrained('packages');
            $table->foreignUuid('zone_id')->constrained('zones');
            $table->dateTime('starts_at', 3);
            $table->dateTime('ends_at', 3);
            $table->text('address');
            $table->unsignedInteger('guests');
            $table->text('dietary_restrictions')->nullable();
            $table->boolean('has_health_restrictions')->default(false);
            $table->dateTime('sensitive_data_consent_at', 3)->nullable();
            $table->text('notes')->nullable();
            $table->json('invoice')->nullable();
            // Versión de los T&C aceptada al enviar la solicitud y cuándo (RF-21).
            $table->string('terms_version', 60);
            $table->dateTime('terms_accepted_at', 3);
            // Montos calculados en el servidor al crear la solicitud (nunca vienen del navegador).
            $table->unsignedInteger('price_per_person_cents');
            $table->unsignedInteger('total_cents');
            $table->unsignedInteger('commission_cents');
            $table->unsignedInteger('ally_payout_cents');
            $table->string('status', 16);
            $table->dateTime('acceptance_deadline', 3);
            $table->dateTime('payment_deadline', 3)->nullable();
            $table->boolean('non_refundable')->default(false);
            $table->text('checkout_url')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->dateTime('cancelled_at', 3)->nullable();
            $table->string('cancelled_by', 8)->nullable();
            $table->json('cancellation')->nullable();
            $table->dateTime('reschedule_until', 3)->nullable();
            $table->dateTime('reminder_sent_at', 3)->nullable();
            $table->dateTime('accepted_at', 3)->nullable();
            $table->dateTime('paid_at', 3)->nullable();
            $table->dateTime('completed_at', 3)->nullable();
            $table->dateTime('settled_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            // Control de concurrencia optimista.
            $table->unsignedInteger('version')->default(1);

            $table->index(['diner_id', 'created_at']);
            $table->index(['ally_id', 'starts_at']);
            // Sustituyen a los índices parciales de PostgreSQL (`where status = …`).
            $table->index(['status', 'acceptance_deadline'], 'bookings_pending_acceptance_idx');
            $table->index(['status', 'payment_deadline'], 'bookings_pending_payment_idx');
            $table->index(['status', 'ends_at'], 'bookings_in_service_idx');
            $table->index(['ally_id', 'status', 'starts_at', 'ends_at'], 'bookings_ally_held_idx');
        });
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_status_check CHECK (status IN ('requested', 'accepted', 'confirmed', 'completed', 'settled', 'rejected', 'expired', 'cancelled', 'refunded'))");
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_cancelled_by_check CHECK (cancelled_by IS NULL OR cancelled_by IN ('diner', 'ally'))");
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_time_check CHECK (ends_at > starts_at AND guests >= 1)');
        DB::statement('ALTER TABLE bookings ADD CONSTRAINT bookings_amounts_check CHECK (price_per_person_cents > 0 AND total_cents > 0 AND total_cents = price_per_person_cents * guests AND commission_cents + ally_payout_cents = total_cents)');

        Schema::create('booking_selections', function (Blueprint $table): void {
            $table->foreignUuid('booking_id')->constrained('bookings')->cascadeOnDelete();
            $table->foreignUuid('course_id')->constrained('package_courses');
            $table->foreignUuid('dish_id')->constrained('dishes');
            $table->primary(['booking_id', 'course_id', 'dish_id']);
        });

        // Registro fiel de lo que reporta la pasarela de pagos.
        Schema::create('payments', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings');
            $table->string('provider', 32)->default('mercadopago');
            $table->string('provider_payment_id', 120);
            $table->string('status', 16);
            $table->unsignedInteger('amount_cents');
            $table->char('currency', 3)->default('MXN');
            $table->unsignedInteger('gateway_fee_cents')->default(0);
            // Pagos que requieren revisión manual (monto distinto, reserva vencida, pago duplicado…).
            $table->string('anomaly', 32)->nullable();
            $table->json('raw');
            $table->dateTime('paid_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->unique(['provider', 'provider_payment_id']);
            $table->index('booking_id');
            $table->index(['anomaly', 'created_at']);
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled', 'refunded', 'charged_back'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_anomaly_check CHECK (anomaly IS NULL OR anomaly IN ('reference_mismatch', 'amount_mismatch', 'booking_not_payable', 'duplicate_payment'))");

        // Pagos manuales a aliados.
        Schema::create('payouts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles');
            // Monto neto (ya descontados los cargos pendientes del aliado). Un neto de cero se rechaza antes de llegar aquí.
            $table->unsignedInteger('amount_cents');
            $table->dateTime('paid_at', 3);
            $table->string('transfer_reference');
            $table->foreignUuid('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at', 3);
        });
        DB::statement('ALTER TABLE payouts ADD CONSTRAINT payouts_amount_check CHECK (amount_cents > 0)');

        // Cada reserva solo puede liquidarse una vez (booking_id único).
        Schema::create('payout_bookings', function (Blueprint $table): void {
            $table->foreignUuid('payout_id')->constrained('payouts')->cascadeOnDelete();
            $table->foreignUuid('booking_id')->unique()->constrained('bookings');
            $table->primary(['payout_id', 'booking_id']);
        });

        // Reembolsos: se crean al cancelar una reserva pagada y el administrador los ejecuta.
        Schema::create('refunds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings');
            $table->foreignUuid('payment_id')->nullable()->constrained('payments');
            $table->unsignedInteger('amount_cents');
            $table->text('reason');
            $table->string('cancelled_by', 8)->nullable();
            $table->string('gateway_fee_borne_by', 8)->nullable();
            // Cargo al aliado (comisión de la pasarela cuando él cancela), a descontar de pagos futuros; la columna
            // `ally_charge_payout_id` marca en qué liquidación se descontó (null = todavía pendiente de cobrar).
            $table->unsignedInteger('ally_charge_cents')->default(0);
            $table->foreignUuid('ally_charge_payout_id')->nullable()->constrained('payouts');
            $table->string('status', 16)->default('pending');
            $table->string('provider_refund_id', 120)->nullable();
            $table->foreignUuid('executed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('executed_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            // Un pago puede tener varios reembolsos parciales (p. ej. cancelación y luego una reclamación).
            $table->index('payment_id');
            $table->index(['status', 'created_at']);
            $table->index(['ally_charge_payout_id', 'booking_id'], 'refunds_unsettled_ally_charge_idx');
        });
        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_status_check CHECK (status IN ('pending', 'executed', 'failed'))");
        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_cancelled_by_check CHECK (cancelled_by IS NULL OR cancelled_by IN ('diner', 'ally'))");
        DB::statement("ALTER TABLE refunds ADD CONSTRAINT refunds_fee_borne_by_check CHECK (gateway_fee_borne_by IS NULL OR gateway_fee_borne_by IN ('diner', 'ally', 'platform'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
        Schema::dropIfExists('payout_bookings');
        Schema::dropIfExists('payouts');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('booking_selections');
        Schema::dropIfExists('bookings');
    }
};
