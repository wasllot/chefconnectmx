<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogos de referencia y aliados (chefs, mixólogos y sommeliers).
 *
 * Montos en centavos de peso mexicano (entero). Textos públicos con un campo por idioma (`*_es`, `*_en`).
 * MySQL no admite DEFAULT en columnas TEXT/JSON: los repositorios siempre escriben el valor ('' o []).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zones', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 120)->unique();
            $table->string('name');
            $table->string('municipality');
            $table->string('state');
        });

        Schema::create('cuisines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('slug', 120)->unique();
            $table->string('name_es');
            $table->string('name_en');
        });

        // Rango de precios sugerido por ChefConnectMX. Es solo una referencia: nunca obliga al aliado.
        Schema::create('price_guidelines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('ally_type', 16);
            $table->string('package_kind', 60);
            $table->unsignedInteger('suggested_min_cents');
            $table->unsignedInteger('suggested_max_cents');
            $table->unique(['ally_type', 'package_kind']);
        });
        DB::statement("ALTER TABLE price_guidelines ADD CONSTRAINT price_guidelines_type_check CHECK (ally_type IN ('chef', 'mixologist', 'sommelier'))");
        DB::statement('ALTER TABLE price_guidelines ADD CONSTRAINT price_guidelines_range_check CHECK (suggested_min_cents > 0 AND suggested_max_cents >= suggested_min_cents)');

        Schema::create('ally_profiles', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('type', 16);
            $table->string('slug', 120)->unique();
            $table->string('display_name');
            $table->string('headline_es')->default('');
            $table->string('headline_en')->default('');
            $table->text('bio_es');
            $table->text('bio_en');
            // Idioma en que el aliado escribió; el otro se propone con traducción asistida y se puede corregir.
            $table->string('source_locale', 2)->default('es');
            $table->unsignedInteger('experience_years');
            $table->json('languages');
            $table->text('transport')->nullable();
            $table->text('certifications')->nullable();
            $table->text('special_conditions')->nullable();
            $table->unsignedInteger('max_events_per_week')->default(3);
            $table->string('avatar_path', 500)->nullable();
            $table->json('gallery_paths');
            // "Aprobado" = el equipo verificó al aliado. "Publicado" (published_at) = además completó su perfil y decidió
            // aparecer. Solo un aliado aprobado Y publicado es visible y reservable.
            $table->string('status', 16)->default('pending');
            $table->dateTime('approved_at', 3)->nullable();
            $table->dateTime('published_at', 3)->nullable();
            // Motivo que el equipo le comunica al aliado cuando rechaza su solicitud.
            $table->text('review_note')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->index(['status', 'type']);
            $table->index(['published_at', 'status', 'type']);
        });
        DB::statement("ALTER TABLE ally_profiles ADD CONSTRAINT ally_profiles_type_check CHECK (type IN ('chef', 'mixologist', 'sommelier'))");
        DB::statement("ALTER TABLE ally_profiles ADD CONSTRAINT ally_profiles_source_locale_check CHECK (source_locale IN ('es', 'en'))");
        DB::statement("ALTER TABLE ally_profiles ADD CONSTRAINT ally_profiles_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'hidden', 'removed'))");
        DB::statement('ALTER TABLE ally_profiles ADD CONSTRAINT ally_profiles_max_events_check CHECK (max_events_per_week > 0)');

        // Datos sensibles del aliado, separados del perfil público. CURP, RFC y CLABE se guardan CIFRADOS (Crypt/APP_KEY),
        // por eso son TEXT: el texto cifrado es mucho más largo que el dato.
        Schema::create('ally_private_details', function (Blueprint $table): void {
            $table->foreignUuid('ally_id')->primary()->constrained('ally_profiles')->cascadeOnDelete();
            $table->text('curp')->nullable();
            $table->text('rfc')->nullable();
            $table->text('clabe')->nullable();
            $table->dateTime('updated_at', 3);
        });

        Schema::create('ally_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->string('type', 32);
            // Ruta dentro del disco privado `ally-documents`; solo la abre el administrador autenticado.
            $table->string('storage_path', 500);
            $table->string('file_name')->nullable();
            $table->string('review_status', 16)->default('pending');
            $table->dateTime('created_at', 3);
            $table->index('ally_id');
        });
        DB::statement("ALTER TABLE ally_documents ADD CONSTRAINT ally_documents_type_check CHECK (type IN ('ine', 'proof_of_address', 'cv', 'professional_photo', 'tax_certificate'))");
        DB::statement("ALTER TABLE ally_documents ADD CONSTRAINT ally_documents_review_check CHECK (review_status IN ('pending', 'approved', 'rejected'))");

        // Avisos por contratación fuera de la plataforma: el segundo permite dar de baja.
        Schema::create('ally_warnings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->text('reason');
            $table->foreignUuid('registered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('created_at', 3);
        });

        Schema::create('ally_zones', function (Blueprint $table): void {
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->foreignUuid('zone_id')->constrained('zones');
            $table->primary(['ally_id', 'zone_id']);
        });

        Schema::create('ally_cuisines', function (Blueprint $table): void {
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->foreignUuid('cuisine_id')->constrained('cuisines');
            $table->primary(['ally_id', 'cuisine_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ally_cuisines');
        Schema::dropIfExists('ally_zones');
        Schema::dropIfExists('ally_warnings');
        Schema::dropIfExists('ally_documents');
        Schema::dropIfExists('ally_private_details');
        Schema::dropIfExists('ally_profiles');
        Schema::dropIfExists('price_guidelines');
        Schema::dropIfExists('cuisines');
        Schema::dropIfExists('zones');
    }
};
