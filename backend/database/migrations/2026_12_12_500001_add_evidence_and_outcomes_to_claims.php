<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reclamaciones con evidencia, plazos y resultados tipificados (M-03).
 *
 * - `claims`: plazo y respuesta del aliado, y el resultado de la resolución (reembolso parcial/total, crédito o sin cambio) con
 *   sus montos en centavos y el reembolso que generó. El descuento al aliado viaja en ese reembolso (`refunds.ally_charge_cents`),
 *   el mecanismo de cargo pendiente que ya descuenta de los pagos futuros; aquí queda la copia para consultarlo.
 * - `claim_evidence`: archivos (fotos/PDF) de cada parte, en el disco privado `claim-evidence`. `claims.evidence_paths` se sigue
 *   llenando con las rutas del comensal por compatibilidad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('claims', function (Blueprint $table): void {
            $table->dateTime('ally_response_deadline', 3)->nullable()->after('evidence_paths');
            $table->text('ally_response')->nullable()->after('ally_response_deadline');
            $table->dateTime('ally_responded_at', 3)->nullable()->after('ally_response');
            $table->string('outcome', 16)->nullable()->after('resolution');
            $table->unsignedInteger('refund_cents')->nullable()->after('outcome');
            $table->unsignedInteger('credit_cents')->nullable()->after('refund_cents');
            $table->unsignedInteger('ally_charge_cents')->default(0)->after('credit_cents');
            $table->foreignUuid('refund_id')->nullable()->after('ally_charge_cents')->constrained('refunds')->nullOnDelete();
        });
        DB::statement("ALTER TABLE claims ADD CONSTRAINT claims_outcome_check CHECK (outcome IS NULL OR outcome IN ('partial_refund', 'full_refund', 'credit', 'no_change'))");

        // Las reclamaciones que ya estaban abiertas reciben el plazo por defecto (48 h desde que se abrieron).
        DB::table('claims')->whereNull('ally_response_deadline')->update([
            'ally_response_deadline' => DB::raw('DATE_ADD(created_at, INTERVAL 48 HOUR)'),
        ]);

        Schema::create('claim_evidence', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('claim_id')->constrained('claims')->cascadeOnDelete();
            // `diner` (al abrir) o `ally` (al responder).
            $table->string('party', 8);
            $table->foreignUuid('uploaded_by')->constrained('users');
            // Ruta dentro del disco privado `claim-evidence`.
            $table->string('storage_path', 500);
            $table->string('file_name', 160);
            // Tipo real (por la firma del archivo), no el que declaró el navegador.
            $table->string('content_type', 60);
            $table->unsignedInteger('size_bytes');
            $table->dateTime('created_at', 3);
            $table->index(['claim_id', 'created_at']);
        });
        DB::statement("ALTER TABLE claim_evidence ADD CONSTRAINT claim_evidence_party_check CHECK (party IN ('diner', 'ally'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('claim_evidence');
        DB::statement('ALTER TABLE claims DROP CONSTRAINT claims_outcome_check');
        Schema::table('claims', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('refund_id');
            $table->dropColumn([
                'ally_response_deadline', 'ally_response', 'ally_responded_at', 'outcome', 'refund_cents', 'credit_cents', 'ally_charge_cents',
            ]);
        });
    }
};
