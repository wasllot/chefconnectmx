<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Operación de reservas (F5): alergias estructuradas (P-05) y check-in del aliado (A-04).
 *
 * - `allergens`: lista JSON de códigos (`App\Domain\Booking\Allergen`). El repositorio siempre escribe un arreglo (`[]` si no
 *   hay); la columna admite NULL (= sin alérgenos) porque MySQL no permite DEFAULT en JSON y hay inserciones directas (datos de
 *   demostración, accesorios de prueba) que no la conocen. Las filas existentes se rellenan con `[]`.
 * - `allergy_severity`: `none` | `mild` | `severe`.
 * - `allergies_confirmed_at`: el aliado confirmó expresamente, al aceptar, que puede atender las alergias.
 * - `attendance_confirmed_at`, `on_the_way_at`, `started_at`, `finished_at`: check-in del aliado (evidencia para reclamaciones
 *   y liquidación; el paquete de evidencia de reclamaciones las lee).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->json('allergens')->nullable()->after('dietary_restrictions');
            $table->string('allergy_severity', 8)->default('none')->after('allergens');
            $table->dateTime('allergies_confirmed_at', 3)->nullable()->after('allergy_severity');
            $table->dateTime('attendance_confirmed_at', 3)->nullable()->after('settled_at');
            $table->dateTime('on_the_way_at', 3)->nullable()->after('attendance_confirmed_at');
            $table->dateTime('started_at', 3)->nullable()->after('on_the_way_at');
            $table->dateTime('finished_at', 3)->nullable()->after('started_at');
        });

        DB::table('bookings')->whereNull('allergens')->update(['allergens' => '[]']);
        DB::statement("ALTER TABLE bookings ADD CONSTRAINT bookings_allergy_severity_check CHECK (allergy_severity IN ('none', 'mild', 'severe'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bookings DROP CONSTRAINT bookings_allergy_severity_check');
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn([
                'allergens', 'allergy_severity', 'allergies_confirmed_at',
                'attendance_confirmed_at', 'on_the_way_at', 'started_at', 'finished_at',
            ]);
        });
    }
};
