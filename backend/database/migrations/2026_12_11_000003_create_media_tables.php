<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Biblioteca de medios del CMS (docs/research/03 §6.3): carpetas, archivos con sus derivados WebP y dónde se usa cada uno.
 * Los archivos viven en el disco público `ally-media` bajo `cms/AAAA/MM/`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_folders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('parent_id')->nullable();
            $table->string('name', 120);
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->index('parent_id');
            $table->foreign('parent_id')->references('id')->on('media_folders')->restrictOnDelete();
        });

        Schema::create('media_assets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('folder_id')->nullable();
            $table->string('disk', 20);
            // Ruta relativa dentro del disco (`cms/2027/01/<uuid>.jpg`); el front arma la URL con `mediaBaseUrl`.
            $table->string('path', 255)->unique();
            $table->string('original_name', 255);
            // Tipo por la firma real de los bytes, no por la extensión.
            $table->string('mime', 60);
            $table->unsignedBigInteger('size_bytes');
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->char('sha256', 64);
            $table->json('alt');
            $table->json('title');
            $table->json('caption');
            $table->unsignedTinyInteger('focal_x');
            $table->unsignedTinyInteger('focal_y');
            $table->json('variants');
            $table->char('dominant_color', 7)->nullable();
            $table->uuid('uploaded_by')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->dateTime('deleted_at', 3)->nullable();
            $table->index('sha256');
            $table->index('folder_id');
            $table->index(['deleted_at', 'created_at']);
            $table->foreign('folder_id')->references('id')->on('media_folders')->nullOnDelete();
        });
        DB::statement('ALTER TABLE media_assets ADD CONSTRAINT media_assets_focal_check CHECK (focal_x BETWEEN 0 AND 100 AND focal_y BETWEEN 0 AND 100)');
        DB::statement("ALTER TABLE media_assets ADD CONSTRAINT media_assets_mime_check CHECK (mime IN ('image/jpeg', 'image/png', 'image/webp', 'image/avif', 'application/pdf'))");

        // Quién usa cada medio (se recalcula al guardar y al publicar): impide borrar un medio en uso.
        Schema::create('media_usages', function (Blueprint $table): void {
            $table->foreignUuid('asset_id')->constrained('media_assets')->cascadeOnDelete();
            $table->string('entity_type', 12);
            $table->string('entity_id', 64);
            $table->primary(['asset_id', 'entity_type', 'entity_id']);
            $table->index(['entity_type', 'entity_id']);
        });
        DB::statement("ALTER TABLE media_usages ADD CONSTRAINT media_usages_type_check CHECK (entity_type IN ('page', 'block', 'template', 'global', 'seo', 'setting'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('media_usages');
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('media_folders');
    }
};
