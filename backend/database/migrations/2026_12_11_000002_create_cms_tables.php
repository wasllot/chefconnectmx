<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contenido del builder (docs/research/03 §6.3): páginas, versiones, globales (encabezado, pie, aviso, contacto), bloques
 * reutilizables, plantillas de página y enlaces de cada página publicada (para huérfanas y auditoría).
 *
 * Convenciones: ids CHAR(36) generados por la aplicación, fechas DATETIME(3) en UTC, JSON siempre escrito por el repositorio,
 * listas de valores con CHECK (no ENUM) como el resto del esquema.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('translation_group_id');
            $table->string('locale', 2);
            // Sin prefijo de idioma: `/nosotros`, `/` para la portada.
            $table->string('path', 190);
            // Igual a `path` salvo en las archivadas (NULL): MySQL no tiene índices parciales y así archivar libera la ruta.
            $table->string('live_path', 190)->nullable();
            $table->string('template', 20);
            $table->string('title', 160);
            $table->string('status', 12);
            $table->uuid('published_version_id')->nullable();
            $table->uuid('draft_version_id')->nullable();
            // Versión que publicará la tarea programada en `publish_at` (la página puede seguir publicada con la anterior).
            $table->uuid('scheduled_version_id')->nullable();
            $table->dateTime('publish_at', 3)->nullable();
            $table->dateTime('unpublish_at', 3)->nullable();
            $table->uuid('parent_id')->nullable();
            $table->boolean('is_system');
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->dateTime('published_at', 3)->nullable();
            $table->dateTime('deleted_at', 3)->nullable();

            $table->unique(['locale', 'live_path']);
            $table->index(['status', 'publish_at']);
            $table->index(['status', 'unpublish_at']);
            $table->index('translation_group_id');
            $table->index('parent_id');
            $table->foreign('parent_id')->references('id')->on('pages')->nullOnDelete();
        });
        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_locale_check CHECK (locale IN ('es', 'en'))");
        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_status_check CHECK (status IN ('draft', 'published', 'scheduled', 'archived'))");
        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_template_check CHECK (template IN ('default', 'landing', 'legal', 'home'))");
        DB::statement("ALTER TABLE pages ADD CONSTRAINT pages_path_check CHECK (path LIKE '/%')");
        DB::statement('ALTER TABLE pages ADD CONSTRAINT pages_live_path_check CHECK (live_path IS NULL OR live_path = path)');

        Schema::create('page_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('page_id')->constrained('pages')->cascadeOnDelete();
            // Número consecutivo por página: control de concurrencia optimista (`baseVersionNo`).
            $table->unsignedInteger('version_no');
            $table->string('kind', 10);
            $table->json('content');
            $table->unsignedSmallInteger('content_schema');
            $table->char('content_sha1', 40);
            $table->unsignedInteger('word_count');
            $table->string('note', 200)->nullable();
            $table->uuid('created_by')->nullable();
            $table->dateTime('created_at', 3);

            $table->unique(['page_id', 'version_no']);
            $table->index(['page_id', 'kind', 'version_no']);
        });
        DB::statement("ALTER TABLE page_versions ADD CONSTRAINT page_versions_kind_check CHECK (kind IN ('autosave', 'draft', 'published'))");
        DB::statement('ALTER TABLE page_versions ADD CONSTRAINT page_versions_no_check CHECK (version_no >= 1)');

        // `key` es palabra reservada en MySQL: la columna se llama `global_key`.
        Schema::create('site_globals', function (Blueprint $table): void {
            $table->string('global_key', 20);
            $table->string('locale', 2);
            $table->json('draft');
            // NULL = nunca publicada.
            $table->json('published')->nullable();
            $table->dateTime('published_at', 3)->nullable();
            $table->uuid('updated_by')->nullable();
            $table->dateTime('updated_at', 3);
            $table->primary(['global_key', 'locale']);
        });
        DB::statement("ALTER TABLE site_globals ADD CONSTRAINT site_globals_key_check CHECK (global_key IN ('header', 'footer', 'announcement', 'contact'))");
        DB::statement("ALTER TABLE site_globals ADD CONSTRAINT site_globals_locale_check CHECK (locale IN ('es', 'en'))");

        Schema::create('cms_blocks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('kind', 12);
            $table->json('content');
            $table->uuid('thumbnail_media_id')->nullable();
            $table->uuid('created_by')->nullable();
            $table->uuid('updated_by')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
        });
        DB::statement("ALTER TABLE cms_blocks ADD CONSTRAINT cms_blocks_kind_check CHECK (kind IN ('section', 'component'))");

        // Qué páginas usan cada bloque (se recalcula al guardar y al publicar): impide borrar un bloque en uso.
        Schema::create('cms_block_usages', function (Blueprint $table): void {
            $table->foreignUuid('block_id')->constrained('cms_blocks')->cascadeOnDelete();
            $table->foreignUuid('page_id')->constrained('pages')->cascadeOnDelete();
            $table->primary(['block_id', 'page_id']);
            $table->index('page_id');
        });

        Schema::create('page_templates', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 120);
            $table->string('description', 500);
            // NULL = sirve para ambos idiomas.
            $table->string('locale', 2)->nullable();
            $table->json('content');
            $table->uuid('thumbnail_media_id')->nullable();
            $table->boolean('is_builtin');
            $table->uuid('created_by')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
        });
        DB::statement("ALTER TABLE page_templates ADD CONSTRAINT page_templates_locale_check CHECK (locale IS NULL OR locale IN ('es', 'en'))");

        // Enlaces de las páginas publicadas y de los globales publicados: páginas huérfanas y auditoría.
        Schema::create('page_links', function (Blueprint $table): void {
            $table->id();
            $table->string('from_type', 12);
            $table->string('from_id', 64);
            $table->string('locale', 2);
            // Ruta interna normalizada, sin prefijo de idioma (NULL si el enlace es externo).
            $table->string('to_path', 190)->nullable();
            $table->string('to_url', 500);
            $table->string('anchor_text', 200);
            $table->string('rel', 60);
            $table->boolean('is_internal');
            $table->dateTime('updated_at', 3);
            $table->index(['from_type', 'from_id']);
            $table->index(['is_internal', 'locale', 'to_path']);
        });
        DB::statement("ALTER TABLE page_links ADD CONSTRAINT page_links_from_check CHECK (from_type IN ('page', 'global'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('page_links');
        Schema::dropIfExists('page_templates');
        Schema::dropIfExists('cms_block_usages');
        Schema::dropIfExists('cms_blocks');
        Schema::dropIfExists('site_globals');
        Schema::dropIfExists('page_versions');
        Schema::dropIfExists('pages');
    }
};
