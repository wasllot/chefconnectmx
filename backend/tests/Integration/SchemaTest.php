<?php

declare(strict_types=1);

namespace Tests\Integration;

use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * Esquema de MySQL: migraciones, datos de referencia y restricciones de integridad que SÍ se conservaron al pasar de PostgreSQL
 * (los CHECK, las llaves únicas y las foráneas). Lo que PostgreSQL resolvía con restricciones de exclusión (empalme de eventos
 * de un aliado, escalones de precio) lo garantizan el repositorio y el dominio: ver `MySqlBookingRepository` y `PriceTiers`.
 */
final class SchemaTest extends IntegrationTestCase
{
    public function test_aplica_las_migraciones_y_el_seed_de_referencia(): void
    {
        $this->assertSame(6, DB::table('zones')->count());
        $this->assertGreaterThan(0, DB::table('cuisines')->count());
    }

    public function test_no_inventa_rangos_de_precio_sugeridos(): void
    {
        $this->assertSame(0, DB::table('price_guidelines')->count());
    }

    public function test_el_seed_es_idempotente_y_conserva_los_ids(): void
    {
        $before = DB::table('zones')->where('slug', 'sayulita')->value('id');
        $this->seed(ReferenceDataSeeder::class);

        $this->assertSame(6, DB::table('zones')->count());
        $this->assertSame($before, DB::table('zones')->where('slug', 'sayulita')->value('id'));
    }

    public function test_el_correo_es_unico_sin_distinguir_mayusculas(): void
    {
        $world = $this->seedWorld();
        $existing = (string) DB::table('users')->where('id', $world->dinerId)->value('email');

        $this->assertViolation(fn () => $this->insertUser('00000000-0000-4000-8000-0000000000f1', strtoupper($existing)));
    }

    public function test_rechaza_roles_e_idiomas_desconocidos(): void
    {
        $this->assertViolation(fn () => $this->insertUser('00000000-0000-4000-8000-0000000000f2', 'otro@example.test', role: 'superuser'));
        $this->assertViolation(fn () => $this->insertUser('00000000-0000-4000-8000-0000000000f3', 'otro2@example.test', locale: 'fr'));
    }

    public function test_valida_el_modo_de_cada_tiempo_del_paquete(): void
    {
        $world = $this->seedWorld();

        // choose_n sin cuántos elegir.
        $this->assertViolation(fn () => DB::table('package_courses')->insert([
            'id' => '00000000-0000-4000-8000-0000000000f4', 'package_id' => $world->packageId, 'position' => 9,
            'name_es' => 'X', 'name_en' => 'X', 'mode' => 'choose_n', 'choose_count' => null,
        ]));
        // all_included con un número de platillos a elegir.
        $this->assertViolation(fn () => DB::table('package_courses')->insert([
            'id' => '00000000-0000-4000-8000-0000000000f5', 'package_id' => $world->packageId, 'position' => 10,
            'name_es' => 'X', 'name_en' => 'X', 'mode' => 'all_included', 'choose_count' => 2,
        ]));
    }

    public function test_los_escalones_de_precio_exigen_rangos_y_precios_validos(): void
    {
        $world = $this->seedWorld();

        $this->assertViolation(fn () => $this->insertTier($world, minGuests: 5, maxGuests: 3, priceCents: 100_000));
        $this->assertViolation(fn () => $this->insertTier($world, minGuests: 11, maxGuests: 12, priceCents: 0));
    }

    public function test_exige_montos_de_reserva_consistentes(): void
    {
        $world = $this->seedWorld();

        // total != precio × invitados
        $this->assertViolation(fn () => $this->insertBooking($world, total: 599_999));
        // comisión + pago != total
        $this->assertViolation(fn () => $this->insertBooking($world, commission: 100_000, payout: 100_000));
        // termina antes de empezar
        $this->assertViolation(fn () => $this->insertBooking($world, endsAfterStart: false));
        // estado desconocido
        $this->assertViolation(fn () => $this->insertBooking($world, status: 'perdida'));

        // La reserva consistente sí entra.
        $this->insertBooking($world);
        $this->assertSame(1, DB::table('bookings')->count());
    }

    public function test_la_calificacion_va_de_1_a_5_y_hay_una_resena_por_reserva(): void
    {
        $world = $this->seedWorld();
        $this->insertBooking($world);

        $review = fn (int $rating): bool => DB::table('reviews')->insert([
            'id' => '00000000-0000-4000-8000-0000000000e'.$rating, 'booking_id' => '00000000-0000-4000-8000-0000000000e1',
            'ally_id' => $world->allyId, 'reviewer_id' => $world->dinerId, 'rating' => $rating,
            'comment' => null, 'visible' => true, 'created_at' => Time::now()->format('Y-m-d H:i:s.v'),
        ]);

        $this->assertViolation(fn () => $review(0));
        $this->assertViolation(fn () => $review(6));
        $this->assertTrue($review(5));
        $this->assertViolation(fn () => $review(4)); // booking_id único
    }

    public function test_cada_evento_de_webhook_se_registra_una_sola_vez(): void
    {
        $row = ['provider' => 'mercadopago', 'event_key' => 'payment:1', 'received_at' => Time::now()->format('Y-m-d H:i:s.v')];

        $this->assertSame(1, DB::table('webhook_events')->insertOrIgnore($row + ['id' => '00000000-0000-4000-8000-0000000000d1']));
        $this->assertSame(0, DB::table('webhook_events')->insertOrIgnore($row + ['id' => '00000000-0000-4000-8000-0000000000d2']));
    }

    public function test_los_datos_sensibles_del_aliado_viven_en_una_tabla_aparte(): void
    {
        $world = $this->seedWorld();

        DB::table('ally_private_details')->insert([
            'ally_id' => $world->allyId, 'curp' => null, 'rfc' => null, 'clabe' => null,
            'updated_at' => Time::now()->format('Y-m-d H:i:s.v'),
        ]);

        $columns = array_map('strval', DB::getSchemaBuilder()->getColumnListing('ally_profiles'));
        $this->assertNotContains('clabe', $columns);
        $this->assertNotContains('curp', $columns);
        $this->assertNotContains('rfc', $columns);
    }

    private function assertViolation(callable $statement): void
    {
        try {
            $statement();
        } catch (QueryException) {
            $this->addToAssertionCount(1);

            return;
        }
        $this->fail('La base de datos debió rechazar la operación');
    }

    private function insertUser(string $id, string $email, string $role = 'diner', string $locale = 'es'): void
    {
        $now = Time::now()->format('Y-m-d H:i:s.v');
        DB::table('users')->insert([
            'id' => $id, 'role' => $role, 'full_name' => 'Persona', 'email' => $email, 'phone' => '5555',
            'locale' => $locale, 'password' => '!', 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    private function insertTier(World $world, int $minGuests, int $maxGuests, int $priceCents): void
    {
        DB::table('package_price_tiers')->insert([
            'id' => '00000000-0000-4000-8000-0000000000f9', 'package_id' => $world->packageId,
            'min_guests' => $minGuests, 'max_guests' => $maxGuests, 'price_per_person_cents' => $priceCents,
        ]);
    }

    private function insertBooking(
        World $world,
        int $total = 600_000,
        int $commission = 108_000,
        int $payout = 492_000,
        bool $endsAfterStart = true,
        string $status = 'requested',
    ): void {
        $now = Time::now();
        $starts = Time::daysFromNow(30);
        $ends = $endsAfterStart ? Time::hoursFromNow(30 * 24 + 3) : Time::hoursFromNow(30 * 24 - 3);
        $fmt = static fn (\DateTimeImmutable $d): string => $d->format('Y-m-d H:i:s.v');

        DB::table('bookings')->insert([
            'id' => '00000000-0000-4000-8000-0000000000e1', 'folio' => 'CCMX-SCHEMA1',
            'diner_id' => $world->dinerId, 'ally_id' => $world->allyId, 'package_id' => $world->packageId,
            'zone_id' => $world->zoneId, 'starts_at' => $fmt($starts), 'ends_at' => $fmt($ends),
            'address' => 'Calle Mar 12', 'guests' => 4, 'has_health_restrictions' => false,
            'terms_version' => 'terms-test', 'terms_accepted_at' => $fmt($now),
            'price_per_person_cents' => 150_000, 'total_cents' => $total, 'commission_cents' => $commission,
            'ally_payout_cents' => $payout, 'status' => $status, 'acceptance_deadline' => $fmt(Time::hoursFromNow(24)),
            'non_refundable' => false, 'created_at' => $fmt($now), 'updated_at' => $fmt($now), 'version' => 1,
        ]);
    }
}
