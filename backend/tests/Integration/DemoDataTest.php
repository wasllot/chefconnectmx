<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Application\ReadModels\CatalogReader;
use App\Application\UseCases\Identity\SignIn;
use App\Application\UseCases\Identity\SignInInput;
use App\Application\UserRole;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\MexicanIds;
use App\Domain\Ally\PublishCandidate;
use App\Domain\Ally\PublishReadiness;
use App\Domain\Ally\VerificationCheck;
use App\Domain\Catalog\Course;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\MenuPackage;
use App\Domain\Catalog\MenuPackageValidator;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Pricing\PriceTier;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use App\Domain\Shared\Text;
use App\Infrastructure\Persistence\MySqlCatalogReader;
use Database\Seeders\Demo\DemoCatalog;
use Database\Seeders\Demo\DemoMedia;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\DemoMediaSeeder;
use Database\Seeders\DemoOfferSeeder;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use stdClass;
use Tests\IntegrationTestCase;

/**
 * Los datos de demostración deben ser un ejemplo correcto (equivale a `tests/integration/demo-data.test.ts`): aliados publicados
 * que cumplen la lista de verificación de publicación, para que al guardar un cambio en su perfil no queden despublicados por
 * sorpresa. Las fotos se escriben en un disco `ally-media` falso.
 */
final class DemoDataTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('ally-media');
        Storage::fake('ally-documents'); // `DemoOfferSeeder` deja documentos de muestra en el disco privado.
        $this->seed(DemoDataSeeder::class);
    }

    public function test_cada_aliado_muestra_la_verificacion_completa_y_sus_paquetes_dicen_que_incluyen(): void
    {
        $catalog = $this->app->make(CatalogReader::class);
        foreach (DemoCatalog::ALLIES as $ally) {
            $profile = $catalog->getProfile(AllyType::from($ally['type']), $ally['slug']);
            $this->assertNotNull($profile, $ally['slug']);
            $this->assertSame(VerificationCheck::cases(), $profile->verification->checks, $ally['slug']);
            $this->assertNotNull($profile->verification->reviewedAt, $ally['slug']);
            foreach ($profile->packages as $package) {
                $this->assertTrue(
                    $package->inclusions->equals(PackageInclusions::standardFor($profile->type)),
                    $ally['slug'].': '.$package->name->es,
                );
            }
        }

        // Algunos paquetes traen nota, el detalle del equipo no contradice lo que incluyen y los documentos de muestra existen
        // en el disco privado (la foto es un JPEG).
        $this->assertNotNull(DB::table('packages')->where('name_es', 'Taquiza Gourmet')->value('inclusions_note_es'));
        $this->assertSame(0, DB::table('packages')->where('included_equipment_es', DemoCatalog::LEGACY_EQUIPMENT_ES)->count());
        $documents = DB::table('ally_documents')->get(['type', 'storage_path']);
        $this->assertCount(count(DemoCatalog::ALLIES) * 5, $documents);
        foreach ($documents as $document) {
            $bytes = (string) Storage::disk('ally-documents')->get((string) $document->storage_path);
            $this->assertStringStartsWith($document->type === 'professional_photo' ? "\xFF\xD8\xFF" : '%PDF-', $bytes);
        }
        // CURP y RFC cifrados (nunca en claro) y con formato válido.
        foreach (DB::table('ally_private_details')->get(['curp', 'rfc']) as $row) {
            $crypt = $this->app->make(Encrypter::class);
            $this->assertTrue(MexicanIds::parseCurp($crypt->decryptString((string) $row->curp))->isOk());
            $this->assertTrue(MexicanIds::parseRfc($crypt->decryptString((string) $row->rfc))->isOk());
        }

        // Volver a correrlo no duplica nada.
        $this->seed(DemoOfferSeeder::class);
        $this->assertSame(count(DemoCatalog::ALLIES) * 5, DB::table('ally_documents')->count());
    }

    public function test_cada_aliado_publicado_cumple_la_lista_de_verificacion_de_publicacion(): void
    {
        $rules = BusinessRules::defaults();
        $allies = DB::table('ally_profiles')->get();

        $slugs = $allies->pluck('slug')->all();
        sort($slugs);
        $expected = DemoCatalog::allySlugs();
        sort($expected);
        $this->assertSame($expected, $slugs);

        foreach ($allies as $ally) {
            /** @var stdClass $ally */
            $this->assertNotNull($ally->published_at, $ally->slug);
            $this->assertSame('approved', $ally->status, $ally->slug);

            // La misma lectura que `evaluateStudioReadiness` del TS: biografía en el idioma de origen (o la que haya).
            $bio = Text::trim($ally->source_locale === 'en' ? $ally->bio_en : $ally->bio_es) ?: Text::trim($ally->bio_es) ?: Text::trim($ally->bio_en);
            $packageIds = DB::table('packages')->where('ally_id', $ally->id)->where('active', true)->orderBy('position')->pluck('id')->all();
            $candidate = new PublishCandidate(
                bio: $bio,
                galleryPhotoCount: count((array) json_decode((string) $ally->gallery_paths, true)),
                activePackageCount: count($packageIds),
                zoneCount: DB::table('ally_zones')->where('ally_id', $ally->id)->count(),
                hasPayoutAccount: $this->clabeOf($ally->id) !== null,
                availabilityWindowCount: DB::table('availability_windows')->where('ally_id', $ally->id)->count(),
            );
            $issues = array_map(static fn ($issue): string => $issue->value, PublishReadiness::evaluate($candidate, $rules));

            $invalid = [];
            foreach ($packageIds as $packageId) {
                $validation = MenuPackageValidator::validate($this->menuPackage($ally->id, (string) $packageId));
                if ($validation->isErr()) {
                    $invalid[] = $packageId.': '.$validation->error()->getMessage();
                }
            }

            $this->assertSame(
                ['slug' => $ally->slug, 'issues' => [], 'invalid' => []],
                ['slug' => $ally->slug, 'issues' => $issues, 'invalid' => $invalid],
            );
        }
    }

    public function test_el_perfil_publico_expone_la_galeria_de_fotos(): void
    {
        // Al terminar, `DemoDataSeeder` llama a `DemoMediaSeeder`: la galería de relleno se cambia por las fotos de stock.
        $gallery = DemoMediaSeeder::galleryPathsFor(
            (string) DB::table('users')->where('email', 'mariana@chefconnect.test')->value('id'),
            'mariana-ortega',
        );
        $this->assertSame(
            $gallery,
            json_decode((string) DB::table('ally_profiles')->where('slug', 'mariana-ortega')->value('gallery_paths'), true),
        );

        if (! class_exists(MySqlCatalogReader::class)) {
            $this->markTestSkipped('MySqlCatalogReader todavía no existe (lo escribe el área de persistencia).');
        }
        $profile = $this->app->make(CatalogReader::class)->getProfile(AllyType::Chef, 'mariana-ortega');
        $this->assertNotNull($profile);
        $this->assertSame($gallery, $profile->galleryPaths);
        $this->assertCount(3, $profile->packages);
        $this->assertCount(2, $profile->reviews);
    }

    public function test_las_clabe_de_demostracion_tienen_digito_verificador_valido_y_se_guardan_cifradas(): void
    {
        $rows = DB::table('ally_private_details')
            ->join('ally_profiles', 'ally_profiles.id', '=', 'ally_private_details.ally_id')
            ->get(['ally_profiles.slug', 'ally_private_details.ally_id', 'ally_private_details.clabe']);
        $this->assertCount(count(DemoCatalog::ALLIES), $rows);

        foreach ($rows as $row) {
            /** @var stdClass $row */
            $this->assertStringNotContainsString(DemoCatalog::CLABES[$row->slug], (string) $row->clabe);
            $clabe = $this->clabeOf($row->ally_id);
            $this->assertSame(DemoCatalog::CLABES[$row->slug], $clabe);
            $this->assertTrue(MexicanIds::parseClabe((string) $clabe)->isOk(), $row->slug);
        }
    }

    public function test_las_fotos_de_galeria_existen_en_disco_y_se_pueden_volver_a_sembrar_sin_pisarlas(): void
    {
        $disk = Storage::disk('ally-media');
        foreach (DemoCatalog::allySlugs() as $slug) {
            foreach (DemoMedia::galleryPaths($slug) as $path) {
                $this->assertTrue($disk->exists($path), $path);
                // Firma de un PNG.
                $this->assertSame("\x89PNG", substr((string) $disk->get($path), 0, 4), $path);
            }
        }

        $edited = DemoMedia::galleryPaths('lucia-andrade')[0];
        $disk->put($edited, 'foto que subió la aliada');
        $disk->delete(DemoMedia::galleryPaths('diego-salazar')[2]);

        $this->seed(DemoDataSeeder::class);

        $this->assertSame('foto que subió la aliada', $disk->get($edited));
        $this->assertTrue($disk->exists(DemoMedia::galleryPaths('diego-salazar')[2]));
    }

    public function test_es_idempotente(): void
    {
        $count = fn (): array => array_map(
            static fn (string $table): int => DB::table($table)->count(),
            ['users', 'ally_profiles', 'packages', 'dishes', 'bookings', 'reviews', 'zones', 'cuisines'],
        );
        $before = $count();

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($before, $count());
    }

    public function test_repone_las_cuentas_del_equipo_aunque_ya_haya_aliados(): void
    {
        // Una base de demostración anterior a la cuenta de edición: tiene aliados, pero no la editora.
        DB::table('users')->where('email', 'editor@chefconnect.test')->delete();
        $users = DB::table('users')->count();

        $this->seed(DemoDataSeeder::class);

        $this->assertSame($users + 1, DB::table('users')->count());
        $this->assertSame('editor', DB::table('users')->where('email', 'editor@chefconnect.test')->value('role'));
    }

    public function test_las_cuentas_de_demostracion_entran_con_la_contrasena_comun(): void
    {
        $expected = [
            'admin@chefconnect.test' => UserRole::Admin,
            'editor@chefconnect.test' => UserRole::Editor,
            'comensal@chefconnect.test' => UserRole::Diner,
            'mariana@chefconnect.test' => UserRole::Ally,
            'lucia@chefconnect.test' => UserRole::Ally,
            'sof.a.herrera@chefconnect.test' => UserRole::Diner,
        ];
        foreach ($expected as $email => $role) {
            $session = $this->app->make(SignIn::class)->execute(new SignInInput($email, DemoDataSeeder::DEMO_PASSWORD))->unwrap();
            $this->assertSame($role, $session->user->role, $email);
        }

        // Verificadas (entran aunque se exija verificar el correo) y con la contraseña guardada como hash, nunca en claro.
        $this->assertSame(0, DB::table('users')->whereNull('email_verified_at')->count());
        $this->assertSame(0, DB::table('users')->where('password', DemoDataSeeder::DEMO_PASSWORD)->count());
    }

    public function test_las_resenas_cuelgan_de_reservas_liquidadas_sin_empalmes(): void
    {
        $this->assertSame(count(DemoCatalog::REVIEWS), DB::table('reviews')->where('visible', true)->count());
        $bookings = DB::table('bookings')->orderBy('starts_at')->get();
        $this->assertCount(count(DemoCatalog::REVIEWS), $bookings);
        $this->assertSame(['settled'], $bookings->pluck('status')->unique()->values()->all());
        $this->assertCount(count(DemoCatalog::REVIEWS), $bookings->pluck('folio')->unique());
        $this->assertCount(count(DemoCatalog::REVIEWS), $bookings->pluck('starts_at')->unique());
        // Todas en el pasado (antes del "ahora" de las pruebas).
        $this->assertLessThan('2027-01-10 18:00:00.000', (string) $bookings->max('ends_at'));
    }

    public function test_se_niega_a_correr_fuera_de_desarrollo(): void
    {
        $this->app['env'] = 'production';
        $seeder = $this->app->make(DemoDataSeeder::class);
        $seeder->setContainer($this->app);

        try {
            $seeder->__invoke();
            $this->fail('El seeder de demostración corrió en producción');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('APP_ENV=local', $error->getMessage());
        }
    }

    private function clabeOf(string $allyId): ?string
    {
        $stored = DB::table('ally_private_details')->where('ally_id', $allyId)->value('clabe');

        return $stored === null ? null : $this->app->make(Encrypter::class)->decryptString((string) $stored);
    }

    /** El paquete tal como lo valida el dominio, armado desde la base. */
    private function menuPackage(string $allyId, string $packageId): MenuPackage
    {
        $package = DB::table('packages')->where('id', $packageId)->first();
        $this->assertNotNull($package);

        $courses = [];
        foreach (DB::table('package_courses')->where('package_id', $packageId)->orderBy('position')->get() as $course) {
            /** @var stdClass $course */
            $courses[] = new Course(
                id: $course->id,
                position: (int) $course->position,
                name: new LocalizedText($course->name_es, $course->name_en),
                mode: CourseMode::from($course->mode),
                chooseCount: $course->choose_count === null ? null : (int) $course->choose_count,
                options: array_values(array_map('strval', DB::table('course_options')->where('course_id', $course->id)->pluck('dish_id')->all())),
            );
        }
        $tiers = [];
        foreach (DB::table('package_price_tiers')->where('package_id', $packageId)->orderBy('min_guests')->get() as $tier) {
            /** @var stdClass $tier */
            $tiers[] = new PriceTier((int) $tier->min_guests, (int) $tier->max_guests, Money::fromCents((int) $tier->price_per_person_cents));
        }

        return new MenuPackage(
            id: $packageId,
            allyId: $allyId,
            name: new LocalizedText($package->name_es, $package->name_en),
            description: new LocalizedText($package->description_es, $package->description_en),
            durationMinutes: (int) $package->duration_minutes,
            minGuests: (int) $package->min_guests,
            maxGuests: (int) $package->max_guests,
            courses: $courses,
            tiers: $tiers,
            active: (bool) $package->active,
        );
    }
}
