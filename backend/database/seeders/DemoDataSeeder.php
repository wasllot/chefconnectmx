<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Domain\Ally\AllyType;
use App\Domain\Catalog\PackageInclusions;
use App\Infrastructure\Persistence\Support\PackageInclusionsColumn;
use App\Infrastructure\Persistence\Support\Sql;
use Database\Seeders\Demo\DemoCatalog;
use Database\Seeders\Demo\DemoMedia;
use DateInterval;
use DateTimeImmutable;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Contracts\Hashing\Hasher;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Datos ficticios SOLO para desarrollo local y demostraciones (equivale a `src/infrastructure/dev/demo-data.ts` y
 * `demo-media.ts`). Se niega a correr fuera de `APP_ENV=local` (o `testing`).
 *
 *     php artisan db:seed --class=DemoDataSeeder
 *
 * Cuentas de demostración, todas con la contraseña `DemoDataSeeder::DEMO_PASSWORD` (y el correo ya verificado):
 *   admin@chefconnect.test (administrador) · editor@chefconnect.test (edición de contenido: CMS, medios y SEO) ·
 *   comensal@chefconnect.test (comensal) · mariana@ · alejandro@ · diego@ · lucia@chefconnect.test (aliados publicados).
 *
 * Es idempotente: si ya hay aliados no carga nada más (solo repone las cuentas del equipo y las fotos de relleno que falten en
 * el disco `ally-media`).
 * Para empezar de cero: `php artisan migrate:fresh --seed` y después este seeder.
 */
final class DemoDataSeeder extends Seeder
{
    /** Contraseña común de todas las cuentas de demostración. */
    public const DEMO_PASSWORD = 'ChefConnect2027!';

    private const PHONE = '+52 322 555 0100';

    private ConnectionInterface $db;

    private IdGenerator $ids;

    private string $now;

    private string $passwordHash;

    public function run(ConnectionInterface $db, Clock $clock, IdGenerator $ids, Hasher $hasher, Encrypter $encrypter): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Los datos de demostración solo se cargan con APP_ENV=local (o testing); nunca en producción.');
        }

        $this->call(ReferenceDataSeeder::class);
        DemoMedia::seed(Storage::disk((string) config('chefconnect.storage.public_disk', 'ally-media')), DemoCatalog::allySlugs());

        $this->db = $db;
        $this->ids = $ids;
        $now = $clock->now();
        $this->now = Sql::dateTime($now);
        $this->passwordHash = $hasher->make(self::DEMO_PASSWORD);

        // Las cuentas del equipo se reponen aunque ya haya aliados: así una base de demostración anterior recibe las cuentas
        // nuevas (p. ej. la de edición de contenido) sin volver a cargar todo.
        foreach (DemoCatalog::ACCOUNTS as [$email, $name, $role]) {
            if (! $db->table('users')->where('email', $email)->exists()) {
                $this->createUser($email, $name, $role);
            }
        }

        if ($db->table('ally_profiles')->exists()) {
            $this->command?->info('Ya hay aliados en la base: no se cargan los datos de demostración.');

            return;
        }

        $db->transaction(function () use ($now, $encrypter): void {

            /** @var array<string, string> $zones slug → id */
            $zones = $this->db->table('zones')->pluck('id', 'slug')->all();
            /** @var array<string, string> $cuisines slug → id */
            $cuisines = $this->db->table('cuisines')->pluck('id', 'slug')->all();

            $allyIds = [];
            foreach (DemoCatalog::ALLIES as $ally) {
                $allyIds[$ally['slug']] = $this->createAlly($ally, $zones, $cuisines, $encrypter);
            }

            $this->createReviews($allyIds, $zones['sayulita'], $now);
        });

        $this->command?->info('Datos de demostración cargados. Contraseña de todas las cuentas: '.self::DEMO_PASSWORD);
        $this->call(DemoMediaSeeder::class); // Retratos, galerías y fotos de paquetes (stock; ver DemoMediaSeeder).
        $this->call(DemoOfferSeeder::class); // Evidencia de verificación y notas de «qué incluye» (ver DemoOfferSeeder).
    }

    private function createUser(string $email, string $name, string $role): string
    {
        $id = $this->ids->uuid();
        $this->db->table('users')->insert([
            'id' => $id,
            'role' => $role,
            'full_name' => $name,
            'email' => $email,
            'phone' => self::PHONE,
            'locale' => 'es',
            'password' => $this->passwordHash,
            // Verificadas: así se puede entrar aunque AUTH_REQUIRE_EMAIL_VERIFICATION=true.
            'email_verified_at' => $this->now,
            'terms_version' => 'demo',
            'terms_accepted_at' => $this->now,
            'privacy_version' => 'demo',
            'privacy_accepted_at' => $this->now,
            'created_at' => $this->now,
            'updated_at' => $this->now,
        ]);

        return $id;
    }

    /**
     * @param  array<string, mixed>  $ally  Una entrada de `DemoCatalog::ALLIES`.
     * @param  array<string, string>  $zones
     * @param  array<string, string>  $cuisines
     */
    private function createAlly(array $ally, array $zones, array $cuisines, Encrypter $encrypter): string
    {
        /** @var array{email: string, name: string, type: string, slug: string, headlineEs: string, headlineEn: string, bioEs: string, bioEn: string, years: int, languages: list<string>, zones: list<string>, cuisines: list<string>, weekdays: list<int>, hours: array{string, string}, packages: list<array<string, mixed>>} $ally */
        $userId = $this->createUser($ally['email'], $ally['name'], 'ally');
        $allyId = $this->ids->uuid();

        $this->db->table('ally_profiles')->insert([
            'id' => $allyId,
            'user_id' => $userId,
            'type' => $ally['type'],
            'slug' => $ally['slug'],
            'display_name' => $ally['name'],
            'headline_es' => $ally['headlineEs'],
            'headline_en' => $ally['headlineEn'],
            'bio_es' => $ally['bioEs'],
            'bio_en' => $ally['bioEn'],
            'source_locale' => 'es',
            'experience_years' => $ally['years'],
            'languages' => Sql::json($ally['languages']),
            'transport' => 'Auto propio',
            'certifications' => null,
            'special_conditions' => null,
            'max_events_per_week' => 4,
            'avatar_path' => null,
            'gallery_paths' => Sql::json(DemoMedia::galleryPaths($ally['slug'])),
            'status' => 'approved',
            'approved_at' => $this->now,
            'published_at' => $this->now,
            'review_note' => null,
            'created_at' => $this->now,
            'updated_at' => $this->now,
        ]);
        // La CLABE se guarda cifrada con APP_KEY, igual que la escriben los repositorios.
        $this->db->table('ally_private_details')->insert([
            'ally_id' => $allyId,
            'curp' => null,
            'rfc' => null,
            'clabe' => $encrypter->encryptString(DemoCatalog::CLABES[$ally['slug']]),
            'updated_at' => $this->now,
        ]);

        $this->db->table('ally_zones')->insert(array_map(
            static fn (string $slug): array => ['ally_id' => $allyId, 'zone_id' => $zones[$slug]],
            $ally['zones'],
        ));
        $this->db->table('ally_cuisines')->insert(array_map(
            static fn (string $slug): array => ['ally_id' => $allyId, 'cuisine_id' => $cuisines[$slug]],
            $ally['cuisines'],
        ));
        $this->db->table('availability_windows')->insert(array_map(
            fn (int $weekday): array => [
                'id' => $this->ids->uuid(),
                'ally_id' => $allyId,
                'iso_weekday' => $weekday,
                'start_time' => $ally['hours'][0].':00',
                'end_time' => $ally['hours'][1].':00',
            ],
            $ally['weekdays'],
        ));

        $dishIds = []; // por nombre en español, dentro del aliado
        foreach ($ally['packages'] as $position => $package) {
            $this->createPackage($allyId, AllyType::from($ally['type']), $position, $package, $dishIds);
        }

        return $allyId;
    }

    /**
     * @param  array<string, mixed>  $package  Un paquete de `DemoCatalog::ALLIES`.
     * @param  array<string, string>  $dishIds  Platillos ya creados del aliado (se reutilizan entre paquetes).
     */
    private function createPackage(string $allyId, AllyType $type, int $position, array $package, array &$dishIds): void
    {
        /** @var array{es: string, en: string, descEs: string, descEn: string, minutes: int, guests: array{int, int}, tiers: list<array{int, int, int}>, courses: list<array{es: string, en: string, mode: string, choose: ?int, dishes: list<array{string, string, string}>}>} $package */
        $packageId = $this->ids->uuid();
        $this->db->table('packages')->insert([
            'id' => $packageId,
            'ally_id' => $allyId,
            'position' => $position,
            'name_es' => $package['es'],
            'name_en' => $package['en'],
            'description_es' => $package['descEs'],
            'description_en' => $package['descEn'],
            'pairing_es' => null,
            'pairing_en' => null,
            'included_equipment_es' => DemoCatalog::EQUIPMENT[$type->value][0],
            'included_equipment_en' => DemoCatalog::EQUIPMENT[$type->value][1],
            // «Qué incluye / qué no» (P-01): el reparto estándar del tipo de aliado; las notas las agrega DemoOfferSeeder.
            'inclusions' => PackageInclusionsColumn::write(PackageInclusions::standardFor($type)),
            'inclusions_note_es' => null,
            'inclusions_note_en' => null,
            'duration_minutes' => $package['minutes'],
            'min_guests' => $package['guests'][0],
            'max_guests' => $package['guests'][1],
            'photo_path' => null,
            'active' => true,
            'created_at' => $this->now,
            'updated_at' => $this->now,
        ]);
        $this->db->table('package_price_tiers')->insert(array_map(
            fn (array $tier): array => [
                'id' => $this->ids->uuid(),
                'package_id' => $packageId,
                'min_guests' => $tier[0],
                'max_guests' => $tier[1],
                'price_per_person_cents' => $tier[2] * 100,
            ],
            $package['tiers'],
        ));

        foreach ($package['courses'] as $index => $course) {
            $courseId = $this->ids->uuid();
            $this->db->table('package_courses')->insert([
                'id' => $courseId,
                'package_id' => $packageId,
                'position' => $index + 1,
                'name_es' => $course['es'],
                'name_en' => $course['en'],
                'mode' => $course['mode'],
                'choose_count' => $course['mode'] === 'choose_n' ? ($course['choose'] ?? 1) : null,
            ]);
            foreach ($course['dishes'] as [$category, $nameEs, $nameEn]) {
                if (! isset($dishIds[$nameEs])) {
                    $dishIds[$nameEs] = $this->ids->uuid();
                    $this->db->table('dishes')->insert([
                        'id' => $dishIds[$nameEs],
                        'ally_id' => $allyId,
                        'category' => $category,
                        'name_es' => $nameEs,
                        'name_en' => $nameEn,
                        'description_es' => '',
                        'description_en' => '',
                        'photo_path' => null,
                        'active' => true,
                        'created_at' => $this->now,
                        'updated_at' => $this->now,
                    ]);
                }
                $this->db->table('course_options')->insert(['course_id' => $courseId, 'dish_id' => $dishIds[$nameEs]]);
            }
        }
    }

    /**
     * Reseñas de ejemplo. Cada una cuelga de una reserva concluida y liquidada ficticia, en una fecha distinta (un mismo
     * aliado no puede tener dos eventos empalmados).
     *
     * @param  array<string, string>  $allyIds  slug → id
     */
    private function createReviews(array $allyIds, string $zoneId, DateTimeImmutable $now): void
    {
        foreach (DemoCatalog::REVIEWS as $index => $review) {
            $allyId = $allyIds[$review['ally']];
            $packageId = (string) $this->db->table('packages')->where('ally_id', $allyId)->orderBy('position')->value('id');
            $reviewerId = $this->createUser(DemoCatalog::reviewerEmail($review['reviewer']), $review['reviewer'], 'diner');

            $when = $now->sub(new DateInterval('P'.(45 + $index * 3).'D'));
            $at = Sql::dateTime($when);
            $bookingId = $this->ids->uuid();
            $this->db->table('bookings')->insert([
                'id' => $bookingId,
                'folio' => sprintf('CCMX-DEMO%04d', $index + 1),
                'diner_id' => $reviewerId,
                'ally_id' => $allyId,
                'package_id' => $packageId,
                'zone_id' => $zoneId,
                'starts_at' => $at,
                'ends_at' => Sql::dateTime($when->add(new DateInterval('PT3H'))),
                'address' => 'Dirección de ejemplo',
                'guests' => 4,
                'dietary_restrictions' => null,
                'has_health_restrictions' => false,
                'sensitive_data_consent_at' => null,
                'notes' => null,
                'invoice' => null,
                'terms_version' => 'demo',
                'terms_accepted_at' => $at,
                'price_per_person_cents' => 100_000,
                'total_cents' => 400_000,
                'commission_cents' => 72_000,
                'ally_payout_cents' => 328_000,
                'status' => 'settled',
                'acceptance_deadline' => $at,
                'payment_deadline' => null,
                'non_refundable' => false,
                'checkout_url' => null,
                'rejection_reason' => null,
                'cancelled_at' => null,
                'cancelled_by' => null,
                'cancellation' => null,
                'reschedule_until' => null,
                'reminder_sent_at' => null,
                'accepted_at' => $at,
                'paid_at' => $at,
                'completed_at' => $at,
                'settled_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
                'version' => 1,
            ]);
            $this->db->table('reviews')->insert([
                'id' => $this->ids->uuid(),
                'booking_id' => $bookingId,
                'ally_id' => $allyId,
                'reviewer_id' => $reviewerId,
                'rating' => $review['rating'],
                'comment' => $review['comment'],
                'visible' => true,
                'created_at' => $this->now,
            ]);
        }
    }
}
