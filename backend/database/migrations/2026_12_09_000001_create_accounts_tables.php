<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cuentas: usuarios con sus datos de negocio, tokens de acceso (Sanctum) y enlaces de un solo uso del correo
 * (verificación de cuenta y recuperación de contraseña).
 *
 * Antes la identidad vivía en Supabase Auth (`auth.users`); ahora `users` guarda también la contraseña (hash).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('role', 16)->default('diner');
            $table->string('full_name');
            // La colación utf8mb4_unicode_ci no distingue mayúsculas: equivale al índice `lower(email)` de PostgreSQL.
            $table->string('email')->unique();
            $table->string('phone', 40);
            $table->string('locale', 2)->default('es');
            $table->string('password');
            $table->dateTime('email_verified_at', 3)->nullable();
            $table->string('terms_version', 60)->nullable();
            $table->dateTime('terms_accepted_at', 3)->nullable();
            $table->string('privacy_version', 60)->nullable();
            $table->dateTime('privacy_accepted_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
        });
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_check CHECK (role IN ('diner', 'ally', 'admin'))");
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_locale_check CHECK (locale IN ('es', 'en'))");
        DB::statement('ALTER TABLE users ADD CONSTRAINT users_full_name_check CHECK (CHAR_LENGTH(TRIM(full_name)) > 0)');

        // Tokens de acceso de Sanctum. `users.id` es un UUID, por eso `uuidMorphs` y no `morphs`.
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        // Enlaces de un solo uso que se mandan por correo. Solo se guarda el hash del código (SHA-256).
        Schema::create('email_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 24);
            $table->char('token_hash', 64)->unique();
            $table->dateTime('expires_at', 3);
            $table->dateTime('used_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->index(['user_id', 'type']);
        });
        DB::statement("ALTER TABLE email_links ADD CONSTRAINT email_links_type_check CHECK (type IN ('verify_email', 'reset_password'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('email_links');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('users');
    }
};
