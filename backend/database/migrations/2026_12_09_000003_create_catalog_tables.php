<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Platillos, paquetes con sus tiempos, escalones de precio y disponibilidad. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dishes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->string('category', 16);
            $table->string('name_es')->default('');
            $table->string('name_en')->default('');
            $table->text('description_es');
            $table->text('description_en');
            $table->string('photo_path', 500)->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->index('ally_id');
        });
        DB::statement("ALTER TABLE dishes ADD CONSTRAINT dishes_category_check CHECK (category IN ('starter', 'main', 'dessert', 'drink', 'wine'))");

        Schema::create('packages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->smallInteger('position')->default(0);
            $table->string('name_es')->default('');
            $table->string('name_en')->default('');
            $table->text('description_es');
            $table->text('description_en');
            $table->text('pairing_es')->nullable();
            $table->text('pairing_en')->nullable();
            $table->text('included_equipment_es')->nullable();
            $table->text('included_equipment_en')->nullable();
            $table->unsignedInteger('duration_minutes');
            $table->unsignedInteger('min_guests');
            $table->unsignedInteger('max_guests');
            $table->string('photo_path', 500)->nullable();
            $table->boolean('active')->default(true);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->index('ally_id');
        });
        DB::statement('ALTER TABLE packages ADD CONSTRAINT packages_duration_check CHECK (duration_minutes > 0)');
        DB::statement('ALTER TABLE packages ADD CONSTRAINT packages_guests_check CHECK (min_guests >= 1 AND max_guests >= min_guests)');

        // Tiempos de cada paquete: "todo incluido" o "elige N de M platillos".
        Schema::create('package_courses', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('package_id')->constrained('packages')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->string('name_es')->default('');
            $table->string('name_en')->default('');
            $table->string('mode', 16);
            $table->unsignedInteger('choose_count')->nullable();
            $table->unique(['package_id', 'position']);
        });
        DB::statement("ALTER TABLE package_courses ADD CONSTRAINT package_courses_mode_check CHECK ((mode = 'all_included' AND choose_count IS NULL) OR (mode = 'choose_n' AND choose_count IS NOT NULL AND choose_count >= 1))");

        Schema::create('course_options', function (Blueprint $table): void {
            $table->foreignUuid('course_id')->constrained('package_courses')->cascadeOnDelete();
            $table->foreignUuid('dish_id')->constrained('dishes')->restrictOnDelete();
            $table->primary(['course_id', 'dish_id']);
        });

        // Escalones de precio por persona según el número de invitados. MySQL no tiene restricciones de exclusión: que no
        // se traslapen lo garantiza el dominio (PriceTiers) y el guardado transaccional del paquete completo.
        Schema::create('package_price_tiers', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('package_id')->constrained('packages')->cascadeOnDelete();
            $table->unsignedInteger('min_guests');
            $table->unsignedInteger('max_guests');
            $table->unsignedInteger('price_per_person_cents');
            $table->index(['package_id', 'min_guests']);
        });
        DB::statement('ALTER TABLE package_price_tiers ADD CONSTRAINT package_price_tiers_range_check CHECK (min_guests >= 1 AND max_guests >= min_guests AND price_per_person_cents > 0)');

        // Ventana semanal en hora local de México (lunes = 1 … domingo = 7).
        Schema::create('availability_windows', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->unsignedSmallInteger('iso_weekday');
            $table->time('start_time');
            $table->time('end_time');
            $table->index('ally_id');
        });
        DB::statement('ALTER TABLE availability_windows ADD CONSTRAINT availability_windows_check CHECK (iso_weekday BETWEEN 1 AND 7 AND end_time > start_time)');

        Schema::create('availability_blocks', function (Blueprint $table): void {
            $table->foreignUuid('ally_id')->constrained('ally_profiles')->cascadeOnDelete();
            $table->date('blocked_on');
            $table->string('reason')->nullable();
            $table->primary(['ally_id', 'blocked_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('availability_blocks');
        Schema::dropIfExists('availability_windows');
        Schema::dropIfExists('package_price_tiers');
        Schema::dropIfExists('course_options');
        Schema::dropIfExists('package_courses');
        Schema::dropIfExists('packages');
        Schema::dropIfExists('dishes');
    }
};
