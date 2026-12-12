<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Application\Actor;
use App\Application\UserRole;
use Illuminate\Support\Facades\DB;

/**
 * Escenario base para las pruebas (equivale a `tests/support/world.ts`): un comensal, un aliado aprobado y publicado que
 * atiende Sayulita todos los días de 10:00 a 24:00 con un paquete "VIP" (entrada incluida, plato fuerte y postre a elegir),
 * escalones de precio y una segunda aliada sin paquetes (para probar autorización y alternativas).
 *
 * Requiere los datos de referencia (`ReferenceDataSeeder`, que `IntegrationTestCase` ya carga).
 */
final readonly class World
{
    /**
     * @param  array{diner: Actor, otherDiner: Actor, ally: Actor, otherAlly: Actor, admin: Actor}  $actors
     * @param  array{string, string}  $mainDishIds
     * @param  array{string, string}  $dessertDishIds
     */
    private function __construct(
        public string $dinerId,
        public string $otherDinerId,
        public string $allyUserId,
        public string $otherAllyUserId,
        public string $adminId,
        public string $allyId,
        public string $otherAllyId,
        public string $zoneId,
        public string $packageId,
        public string $starterCourseId,
        public string $mainCourseId,
        public string $dessertCourseId,
        public array $mainDishIds,
        public array $dessertDishIds,
        public array $actors,
    ) {}

    private static function uuid(int $n): string
    {
        return sprintf('00000000-0000-4000-9000-%012d', $n);
    }

    private static function insertUser(string $id, string $role, string $name, string $locale = 'es'): void
    {
        $now = Time::now()->format('Y-m-d H:i:s.v');
        DB::table('users')->insert([
            'id' => $id,
            'role' => $role,
            'full_name' => $name,
            'email' => str_replace(' ', '.', mb_strtolower($name)).'@example.test',
            'phone' => '+52 322 000 0000',
            'locale' => $locale,
            // Marcador: estas cuentas no inician sesión (las pruebas de identidad crean las suyas con contraseña real).
            'password' => '!',
            'email_verified_at' => $now,
            'terms_version' => 'terms-test',
            'terms_accepted_at' => $now,
            'privacy_version' => 'privacy-test',
            'privacy_accepted_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public static function seed(): self
    {
        $ids = [
            'diner' => self::uuid(1),
            'otherDiner' => self::uuid(2),
            'allyUser' => self::uuid(3),
            'otherAllyUser' => self::uuid(4),
            'admin' => self::uuid(5),
            'ally' => self::uuid(10),
            'otherAlly' => self::uuid(11),
            'pkg' => self::uuid(20),
            'starter' => self::uuid(30),
            'main' => self::uuid(31),
            'dessert' => self::uuid(32),
            'dishes' => [self::uuid(40), self::uuid(41), self::uuid(42), self::uuid(43), self::uuid(44)],
        ];
        $now = Time::now()->format('Y-m-d H:i:s.v');

        self::insertUser($ids['diner'], 'diner', 'Valeria Moreno');
        self::insertUser($ids['otherDiner'], 'diner', 'Thomas Reed', 'en');
        self::insertUser($ids['allyUser'], 'ally', 'Mariana Ortega');
        self::insertUser($ids['otherAllyUser'], 'ally', 'Diego Salazar');
        self::insertUser($ids['admin'], 'admin', 'Equipo ChefConnect');

        $zoneId = (string) DB::table('zones')->where('slug', 'sayulita')->value('id');

        foreach ([
            [$ids['ally'], $ids['allyUser'], 'mariana-ortega', 'Mariana Ortega'],
            [$ids['otherAlly'], $ids['otherAllyUser'], 'diego-salazar', 'Diego Salazar'],
        ] as [$allyId, $userId, $slug, $name]) {
            DB::table('ally_profiles')->insert([
                'id' => $allyId,
                'user_id' => $userId,
                'type' => 'chef',
                'slug' => $slug,
                'display_name' => $name,
                'headline_es' => 'Cocina de autor',
                'headline_en' => 'Signature cuisine',
                'bio_es' => '',
                'bio_en' => '',
                'source_locale' => 'es',
                'experience_years' => 8,
                'languages' => '[]',
                'transport' => null,
                'certifications' => null,
                'special_conditions' => null,
                'max_events_per_week' => 5,
                'avatar_path' => null,
                'gallery_paths' => '[]',
                'status' => 'approved',
                'approved_at' => null,
                'published_at' => $now,
                'review_note' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('ally_zones')->insert(['ally_id' => $allyId, 'zone_id' => $zoneId]);
            for ($weekday = 1; $weekday <= 7; $weekday++) {
                DB::table('availability_windows')->insert([
                    'id' => self::uuid(100 + $weekday + ($allyId === $ids['ally'] ? 0 : 10)),
                    'ally_id' => $allyId,
                    'iso_weekday' => $weekday,
                    'start_time' => '10:00:00',
                    'end_time' => '24:00:00',
                ]);
            }
        }

        DB::table('packages')->insert([
            'id' => $ids['pkg'],
            'ally_id' => $ids['ally'],
            'position' => 0,
            'name_es' => 'Paquete VIP',
            'name_en' => 'VIP Package',
            'description_es' => 'Entrada, plato fuerte y postre',
            'description_en' => 'Starter, main and dessert',
            'pairing_es' => null,
            'pairing_en' => null,
            'included_equipment_es' => null,
            'included_equipment_en' => null,
            'duration_minutes' => 180,
            'min_guests' => 2,
            'max_guests' => 10,
            'photo_path' => null,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('package_price_tiers')->insert([
            ['id' => self::uuid(50), 'package_id' => $ids['pkg'], 'min_guests' => 2, 'max_guests' => 4, 'price_per_person_cents' => 150_000],
            ['id' => self::uuid(51), 'package_id' => $ids['pkg'], 'min_guests' => 5, 'max_guests' => 10, 'price_per_person_cents' => 130_000],
        ]);

        $dishes = [
            [$ids['dishes'][0], 'starter', 'Ceviche de la bahía'],
            [$ids['dishes'][1], 'main', 'Pescado zarandeado'],
            [$ids['dishes'][2], 'main', 'Filete con mole'],
            [$ids['dishes'][3], 'dessert', 'Flan de coco'],
            [$ids['dishes'][4], 'dessert', 'Pay de limón'],
        ];
        DB::table('dishes')->insert(array_map(static fn (array $d): array => [
            'id' => $d[0],
            'ally_id' => $ids['ally'],
            'category' => $d[1],
            'name_es' => $d[2],
            'name_en' => $d[2],
            'description_es' => '',
            'description_en' => '',
            'photo_path' => null,
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ], $dishes));

        DB::table('package_courses')->insert([
            ['id' => $ids['starter'], 'package_id' => $ids['pkg'], 'position' => 1, 'name_es' => 'Entrada', 'name_en' => 'Starter', 'mode' => 'all_included', 'choose_count' => null],
            ['id' => $ids['main'], 'package_id' => $ids['pkg'], 'position' => 2, 'name_es' => 'Plato fuerte', 'name_en' => 'Main', 'mode' => 'choose_n', 'choose_count' => 1],
            ['id' => $ids['dessert'], 'package_id' => $ids['pkg'], 'position' => 3, 'name_es' => 'Postre', 'name_en' => 'Dessert', 'mode' => 'choose_n', 'choose_count' => 1],
        ]);
        DB::table('course_options')->insert([
            ['course_id' => $ids['starter'], 'dish_id' => $ids['dishes'][0]],
            ['course_id' => $ids['main'], 'dish_id' => $ids['dishes'][1]],
            ['course_id' => $ids['main'], 'dish_id' => $ids['dishes'][2]],
            ['course_id' => $ids['dessert'], 'dish_id' => $ids['dishes'][3]],
            ['course_id' => $ids['dessert'], 'dish_id' => $ids['dishes'][4]],
        ]);

        return new self(
            dinerId: $ids['diner'],
            otherDinerId: $ids['otherDiner'],
            allyUserId: $ids['allyUser'],
            otherAllyUserId: $ids['otherAllyUser'],
            adminId: $ids['admin'],
            allyId: $ids['ally'],
            otherAllyId: $ids['otherAlly'],
            zoneId: $zoneId,
            packageId: $ids['pkg'],
            starterCourseId: $ids['starter'],
            mainCourseId: $ids['main'],
            dessertCourseId: $ids['dessert'],
            mainDishIds: [$ids['dishes'][1], $ids['dishes'][2]],
            dessertDishIds: [$ids['dishes'][3], $ids['dishes'][4]],
            actors: [
                'diner' => new Actor($ids['diner'], UserRole::Diner),
                'otherDiner' => new Actor($ids['otherDiner'], UserRole::Diner),
                'ally' => new Actor($ids['allyUser'], UserRole::Ally),
                'otherAlly' => new Actor($ids['otherAllyUser'], UserRole::Ally),
                'admin' => new Actor($ids['admin'], UserRole::Admin),
            ],
        );
    }
}
