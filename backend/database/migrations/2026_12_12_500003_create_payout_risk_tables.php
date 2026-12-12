<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Antifraude de la CLABE (M-06). Ninguna CLABE se guarda en claro aquí: solo su huella (HMAC-SHA256 con una clave derivada de
 * `APP_KEY`), los 4 últimos dígitos y la clave del banco. La CLABE vigente sigue cifrada en `ally_private_details`.
 *
 * - `clabe_changes`: historial de capturas de CLABE (la primera no es un "cambio": `previous_last4` null).
 * - `payout_holds`: retenciones de pago por aliado (cambio de CLABE con fecha de término, o velocidad hasta revisión).
 * - `clabe_blocklist`: CLABEs que no se pueden registrar ni recibir pagos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clabe_changes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->char('fingerprint', 64);
            $table->char('last4', 4);
            $table->char('bank_code', 3);
            // 4 últimos dígitos de la CLABE anterior; null = era la primera.
            $table->char('previous_last4', 4)->nullable();
            $table->boolean('is_change')->default(false);
            $table->foreignUuid('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at', 3);
            $table->index(['ally_id', 'created_at']);
            $table->index('fingerprint');
        });

        Schema::create('payout_holds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->string('kind', 16);
            // null = hasta que el administrador la libere.
            $table->dateTime('held_until', 3)->nullable();
            $table->json('detail');
            $table->dateTime('created_at', 3);
            $table->dateTime('released_at', 3)->nullable();
            $table->foreignUuid('released_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('release_note')->nullable();
            $table->index(['ally_id', 'released_at']);
        });
        DB::statement("ALTER TABLE payout_holds ADD CONSTRAINT payout_holds_kind_check CHECK (kind IN ('clabe_change', 'velocity'))");

        Schema::create('clabe_blocklist', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->char('fingerprint', 64)->unique();
            $table->char('last4', 4);
            $table->char('bank_code', 3);
            $table->text('reason');
            $table->foreignUuid('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clabe_blocklist');
        Schema::dropIfExists('payout_holds');
        Schema::dropIfExists('clabe_changes');
    }
};
