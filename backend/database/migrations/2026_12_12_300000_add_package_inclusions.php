<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Qué incluye / qué no» estructurado por paquete (P-01).
 *
 *  - `inclusions`: mapa JSON concepto → incluido (`{"groceries": true, "beverages": false, …}`) con la lista cerrada de
 *    `App\Domain\Catalog\PackageInclusion`. Va en la fila del paquete, así cada versión archivada conserva lo que se contrató.
 *  - `inclusions_note_{es,en}`: nota libre por idioma (p. ej. «Vajilla para 8; para más invitados, la de la casa»).
 *
 * Las columnas son anulables (MySQL no admite DEFAULT en JSON/TEXT y otras áreas insertan paquetes sin conocerlas); el
 * repositorio siempre escribe `inclusions` y el lector trata `NULL` como el reparto estándar del tipo de aliado.
 *
 * Los paquetes que ya existían se completan con ese reparto estándar (copiado aquí a propósito: una migración no debe cambiar
 * si mañana cambia el dominio): compras, servicio en sitio, limpieza y equipo incluidos; bebidas, vajilla, meseros, propina e
 * IVA aparte. En mixología y sommelería la bebida y la cristalería son el servicio, así que van incluidas.
 */
return new class extends Migration
{
    private const CHEF = [
        'groceries' => true,
        'onsite_service' => true,
        'kitchen_cleanup' => true,
        'cooking_equipment' => true,
        'tableware' => false,
        'beverages' => false,
        'serving_staff' => false,
        'gratuity' => false,
        'vat' => false,
    ];

    private const DRINKS = [
        'groceries' => true,
        'onsite_service' => true,
        'kitchen_cleanup' => true,
        'cooking_equipment' => true,
        'tableware' => true,
        'beverages' => true,
        'serving_staff' => false,
        'gratuity' => false,
        'vat' => false,
    ];

    public function up(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            $table->json('inclusions')->nullable()->after('included_equipment_en');
            $table->text('inclusions_note_es')->nullable()->after('inclusions');
            $table->text('inclusions_note_en')->nullable()->after('inclusions_note_es');
        });

        foreach (['chef' => self::CHEF, 'mixologist' => self::DRINKS, 'sommelier' => self::DRINKS] as $type => $inclusions) {
            DB::table('packages')
                ->whereNull('inclusions')
                ->whereIn('ally_id', DB::table('ally_profiles')->select('id')->where('type', $type))
                ->update(['inclusions' => json_encode($inclusions, JSON_THROW_ON_ERROR)]);
        }
    }

    public function down(): void
    {
        Schema::table('packages', function (Blueprint $table): void {
            $table->dropColumn(['inclusions', 'inclusions_note_es', 'inclusions_note_en']);
        });
    }
};
