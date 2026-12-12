<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulo SEO (docs/research/03 §3.5 y §6.3): metadatos por página/entidad, plantillas por tipo e idioma, ajustes del sitio,
 * redirecciones (instantánea para el `proxy.ts` del front) y registro de 404.
 */
return new class extends Migration
{
    public function up(): void
    {
        // `entity_id` es VARCHAR(64) y no CHAR(36): las ocasiones y el listado se identifican por su clave (`christmas`, `allies`).
        Schema::create('seo_meta', function (Blueprint $table): void {
            $table->string('entity_type', 12);
            $table->string('entity_id', 64);
            $table->string('locale', 2);
            $table->string('seo_title', 160)->nullable();
            $table->string('meta_description', 320)->nullable();
            $table->string('focus_keyphrase', 100)->nullable();
            // Minúsculas y sin acentos: búsqueda de "frase clave ya usada".
            $table->string('focus_keyphrase_norm', 100)->nullable();
            $table->json('related_keyphrases');
            $table->string('canonical_url', 500)->nullable();
            $table->boolean('robots_index');
            $table->boolean('robots_follow');
            $table->json('robots_advanced');
            $table->string('og_title', 160)->nullable();
            $table->string('og_description', 320)->nullable();
            $table->uuid('og_image_media_id')->nullable();
            $table->string('twitter_card', 24);
            $table->string('schema_type', 40)->nullable();
            $table->json('schema_overrides');
            $table->string('breadcrumb_title', 120)->nullable();
            $table->boolean('cornerstone');
            $table->boolean('sitemap_include');
            $table->unsignedTinyInteger('score_seo')->nullable();
            $table->unsignedTinyInteger('score_readability')->nullable();
            $table->json('analysis_snapshot')->nullable();
            $table->dateTime('analyzed_at', 3)->nullable();
            $table->uuid('updated_by')->nullable();
            $table->dateTime('updated_at', 3);
            $table->primary(['entity_type', 'entity_id', 'locale']);
            $table->index(['locale', 'focus_keyphrase_norm']);
        });
        DB::statement("ALTER TABLE seo_meta ADD CONSTRAINT seo_meta_type_check CHECK (entity_type IN ('page', 'ally', 'zone', 'occasion', 'listing'))");
        DB::statement("ALTER TABLE seo_meta ADD CONSTRAINT seo_meta_locale_check CHECK (locale IN ('es', 'en'))");
        DB::statement("ALTER TABLE seo_meta ADD CONSTRAINT seo_meta_twitter_check CHECK (twitter_card IN ('summary', 'summary_large_image'))");
        DB::statement('ALTER TABLE seo_meta ADD CONSTRAINT seo_meta_scores_check CHECK ((score_seo IS NULL OR score_seo <= 100) AND (score_readability IS NULL OR score_readability <= 100))');

        Schema::create('seo_templates', function (Blueprint $table): void {
            $table->string('entity_type', 12);
            $table->string('locale', 2);
            $table->string('title_tpl', 255);
            $table->string('description_tpl', 500);
            $table->string('og_title_tpl', 255)->nullable();
            $table->string('og_description_tpl', 500)->nullable();
            $table->json('robots_default');
            $table->string('schema_type', 40)->nullable();
            $table->uuid('updated_by')->nullable();
            $table->dateTime('updated_at', 3);
            $table->primary(['entity_type', 'locale']);
        });
        DB::statement("ALTER TABLE seo_templates ADD CONSTRAINT seo_templates_type_check CHECK (entity_type IN ('page', 'ally', 'zone', 'occasion', 'listing'))");
        DB::statement("ALTER TABLE seo_templates ADD CONSTRAINT seo_templates_locale_check CHECK (locale IN ('es', 'en'))");

        // `key` es palabra reservada en MySQL: la columna se llama `setting_key`.
        Schema::create('seo_settings', function (Blueprint $table): void {
            $table->string('setting_key', 60)->primary();
            $table->json('value');
            $table->uuid('updated_by')->nullable();
            $table->dateTime('updated_at', 3);
        });

        // Rutas completas como las ve el front (con prefijo de idioma si lo tienen), normalizadas: minúsculas, sin barra final.
        Schema::create('redirects', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Idioma de la ruta de origen (su primer segmento), solo para filtrar; NULL = sin prefijo de idioma.
            $table->string('locale', 2)->nullable();
            $table->string('source_path', 255);
            // SHA-1 de `source_path`: el índice único no choca con el límite de longitud de índice en utf8mb4.
            $table->char('source_hash', 40);
            $table->string('match_type', 8);
            $table->string('target', 500);
            $table->unsignedSmallInteger('status_code');
            $table->boolean('preserve_query');
            $table->boolean('is_active');
            $table->string('origin', 20);
            $table->unsignedBigInteger('hits');
            $table->dateTime('last_hit_at', 3)->nullable();
            $table->string('note', 255)->nullable();
            $table->uuid('created_by')->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->unique(['match_type', 'source_hash']);
            $table->index(['is_active', 'match_type']);
            $table->index('origin');
        });
        DB::statement("ALTER TABLE redirects ADD CONSTRAINT redirects_match_check CHECK (match_type IN ('exact', 'prefix', 'regex'))");
        DB::statement('ALTER TABLE redirects ADD CONSTRAINT redirects_status_check CHECK (status_code IN (301, 302, 307, 308, 410, 451))');
        DB::statement("ALTER TABLE redirects ADD CONSTRAINT redirects_origin_check CHECK (origin IN ('manual', 'auto_slug_change', 'import'))");
        DB::statement("ALTER TABLE redirects ADD CONSTRAINT redirects_locale_check CHECK (locale IS NULL OR locale IN ('es', 'en'))");

        Schema::create('not_found_log', function (Blueprint $table): void {
            $table->id();
            $table->char('path_hash', 40)->unique();
            $table->string('path', 500);
            $table->string('locale', 2)->nullable();
            $table->string('referrer_host', 190)->nullable();
            $table->unsignedInteger('hits');
            $table->dateTime('first_seen_at', 3);
            $table->dateTime('last_seen_at', 3);
            $table->string('status', 12);
            $table->uuid('redirect_id')->nullable();
            $table->index(['status', 'hits']);
            $table->index('last_seen_at');
        });
        DB::statement("ALTER TABLE not_found_log ADD CONSTRAINT not_found_log_status_check CHECK (status IN ('open', 'ignored', 'redirected'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('not_found_log');
        Schema::dropIfExists('redirects');
        Schema::dropIfExists('seo_settings');
        Schema::dropIfExists('seo_templates');
        Schema::dropIfExists('seo_meta');
    }
};
