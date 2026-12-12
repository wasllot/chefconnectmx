<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Solo desarrollo y pruebas (PAYMENTS_DRIVER=simulated): pagos y reembolsos de la pasarela simulada
 * (`App\Infrastructure\Payments\SimulatedPaymentGateway`). En el TS vivían en memoria; con PHP cada petición es un proceso nuevo,
 * así que se guardan aquí. En producción estas tablas quedan vacías.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulated_payments', function (Blueprint $table): void {
            // Id del pago en la "pasarela" (`SIM-<folio>-<n>`).
            $table->string('provider_payment_id', 120)->primary();
            $table->string('folio', 32)->index();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('gateway_fee_cents');
            $table->string('status', 16);
            $table->dateTime('paid_at', 3)->nullable();
            $table->dateTime('created_at', 3);
        });

        Schema::create('simulated_refunds', function (Blueprint $table): void {
            // La llave de idempotencia identifica el reembolso: repetirla no reembolsa dos veces.
            $table->string('idempotency_key', 190)->primary();
            $table->string('provider_refund_id', 200);
            $table->string('provider_payment_id', 120)->index();
            $table->unsignedInteger('amount_cents');
            $table->dateTime('created_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulated_refunds');
        Schema::dropIfExists('simulated_payments');
    }
};
