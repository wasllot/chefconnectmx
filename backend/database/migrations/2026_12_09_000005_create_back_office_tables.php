<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reclamaciones, reseñas, bitácora, eventos de webhook ya procesados y bandeja de correos de desarrollo. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('claims', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained('bookings');
            $table->foreignUuid('opened_by')->constrained('users');
            $table->string('type', 16);
            $table->text('description');
            $table->json('evidence_paths');
            $table->string('status', 16)->default('open');
            $table->text('resolution')->nullable();
            $table->foreignUuid('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('resolved_at', 3)->nullable();
            $table->dateTime('created_at', 3);
            $table->dateTime('updated_at', 3);
            $table->index(['status', 'booking_id']);
        });
        DB::statement("ALTER TABLE claims ADD CONSTRAINT claims_type_check CHECK (type IN ('noncompliance', 'health', 'damage'))");
        DB::statement("ALTER TABLE claims ADD CONSTRAINT claims_status_check CHECK (status IN ('open', 'resolved'))");

        Schema::create('reviews', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->unique()->constrained('bookings');
            $table->foreignUuid('ally_id')->constrained('ally_profiles');
            $table->foreignUuid('reviewer_id')->constrained('users');
            $table->smallInteger('rating');
            $table->text('comment')->nullable();
            $table->boolean('visible')->default(true);
            $table->dateTime('created_at', 3);
            $table->index(['ally_id', 'visible']);
        });
        DB::statement('ALTER TABLE reviews ADD CONSTRAINT reviews_rating_check CHECK (rating BETWEEN 1 AND 5)');

        // Bitácora de acciones del administrador (RF-17).
        Schema::create('audit_log', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 100);
            $table->string('entity', 100);
            $table->string('entity_id', 100)->nullable();
            $table->json('detail');
            $table->dateTime('created_at', 3);
            $table->index(['entity', 'entity_id']);
        });

        // Eventos de webhook ya procesados: garantiza que cada notificación se aplique una sola vez aunque la pasarela
        // la envíe repetida.
        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('provider', 32);
            $table->string('event_key', 190);
            $table->dateTime('received_at', 3);
            $table->unique(['provider', 'event_key']);
        });

        // Solo desarrollo (MAIL_MAILER=outbox): los correos que la app "envía" se guardan aquí en lugar de salir por SMTP.
        Schema::create('outbox_messages', function (Blueprint $table): void {
            $table->id();
            $table->string('to_address');
            $table->string('subject');
            $table->text('body_text');
            $table->longText('body_html');
            $table->dateTime('created_at', 3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outbox_messages');
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('audit_log');
        Schema::dropIfExists('reviews');
        Schema::dropIfExists('claims');
    }
};
