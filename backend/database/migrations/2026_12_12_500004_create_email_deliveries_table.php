<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bandeja de salida transaccional (M-07): cada correo que la aplicación manda queda aquí con su estado de entrega. Lo envía el
 * trabajo `DeliverEmail` con reintentos y espera exponencial; el administrador lo consulta y reenvía los fallidos.
 *
 * `kind` es el aviso que lo originó (`booking.paymentConfirmed`, `account.claimOpened`…), deducido en la capa de transporte.
 * `locked_until` es el candado de un intento en curso (evita mandar dos veces el mismo correo si dos procesos lo toman).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 80);
            $table->string('to_address');
            $table->string('subject');
            $table->mediumText('body_text');
            $table->longText('body_html');
            $table->string('status', 12);
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->dateTime('next_attempt_at', 3)->nullable();
            $table->dateTime('locked_until', 3)->nullable();
            $table->dateTime('sent_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->index(['status', 'next_attempt_at']);
            $table->index(['kind', 'created_at']);
            $table->index('created_at');
        });
        DB::statement("ALTER TABLE email_deliveries ADD CONSTRAINT email_deliveries_status_check CHECK (status IN ('pending', 'sent', 'failed'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('email_deliveries');
    }
};
