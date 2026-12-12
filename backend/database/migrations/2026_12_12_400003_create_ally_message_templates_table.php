<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plantillas de mensaje del aliado para responder solicitudes (A-02): por ahora solo de rechazo. Un mensaje por idioma
 * (`body_es`, `body_en`; al menos uno con texto) y un motivo tipificado sugerido (`reason_code`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ally_message_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->string('purpose', 16)->default('rejection');
            $table->string('name', 80);
            $table->string('reason_code', 16)->nullable();
            $table->text('body_es');
            $table->text('body_en');
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->index(['ally_id', 'purpose']);
        });
        DB::statement("ALTER TABLE ally_message_templates ADD CONSTRAINT ally_message_templates_purpose_check CHECK (purpose IN ('rejection'))");
        DB::statement("ALTER TABLE ally_message_templates ADD CONSTRAINT ally_message_templates_reason_check CHECK (reason_code IS NULL OR reason_code IN ('unavailable', 'location', 'guests', 'menu', 'lead_time', 'other'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('ally_message_templates');
    }
};
