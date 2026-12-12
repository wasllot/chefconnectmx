<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * Datos de referencia (seguros para producción): zonas y cocinas. Es idempotente (se puede correr cuantas veces haga falta) y los
 * identificadores son estables (UUID v5 del slug), así que son los mismos en todos los entornos.
 *
 * `price_guidelines` (rangos de precio sugeridos) queda vacío a propósito: según la especificación, ChefConnectMX debe definirlos
 * por tipo de aliado y de paquete (pendiente de decisión de los socios); no se inventan cifras de negocio.
 *
 * Los aliados, menús y reservas de demostración NO van aquí: están en `DemoDataSeeder` y solo se cargan en desarrollo.
 */
final class ReferenceDataSeeder extends Seeder
{
    /** @var list<array{string, string, string, string}> slug, nombre, municipio, estado */
    private const ZONES = [
        ['san-pancho', 'San Pancho', 'Bahía de Banderas', 'Nayarit'],
        ['sayulita', 'Sayulita', 'Bahía de Banderas', 'Nayarit'],
        ['punta-de-mita', 'Punta de Mita', 'Bahía de Banderas', 'Nayarit'],
        ['bucerias', 'Bucerías', 'Bahía de Banderas', 'Nayarit'],
        ['nuevo-nayarit', 'Nuevo Nayarit', 'Bahía de Banderas', 'Nayarit'],
        ['puerto-vallarta', 'Puerto Vallarta', 'Puerto Vallarta', 'Jalisco'],
    ];

    /** @var list<array{string, string, string}> slug, nombre en español, nombre en inglés */
    private const CUISINES = [
        ['mexicana', 'Mexicana', 'Mexican'],
        ['italiana', 'Italiana', 'Italian'],
        ['fusion', 'Fusión', 'Fusion'],
        ['mariscos', 'Mariscos', 'Seafood'],
        ['mediterranea', 'Mediterránea', 'Mediterranean'],
        ['asiatica', 'Asiática', 'Asian'],
        ['vegetariana', 'Vegetariana y vegana', 'Vegetarian & vegan'],
        ['cocteleria', 'Coctelería', 'Cocktails'],
        ['vinos', 'Vinos y maridaje', 'Wine & pairing'],
    ];

    public function run(): void
    {
        foreach (self::ZONES as [$slug, $name, $municipality, $state]) {
            DB::table('zones')->insertOrIgnore([
                'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "chefconnectmx:zone:{$slug}")->toString(),
                'slug' => $slug,
                'name' => $name,
                'municipality' => $municipality,
                'state' => $state,
            ]);
        }

        foreach (self::CUISINES as [$slug, $nameEs, $nameEn]) {
            DB::table('cuisines')->insertOrIgnore([
                'id' => Uuid::uuid5(Uuid::NAMESPACE_URL, "chefconnectmx:cuisine:{$slug}")->toString(),
                'slug' => $slug,
                'name_es' => $nameEs,
                'name_en' => $nameEn,
            ]);
        }
    }
}
