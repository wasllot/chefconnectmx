<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\Ally\PublishCandidate;
use App\Domain\Ally\PublishReadiness;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\Text;
use Database\Seeders\Demo\DemoCatalog;
use Database\Seeders\Demo\DemoMedia;
use Database\Seeders\DemoDataSeeder;
use Database\Seeders\DemoMediaSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use stdClass;
use Tests\IntegrationTestCase;

/**
 * Fotos de stock de los aliados de demostración (`DemoMediaSeeder`, que `DemoDataSeeder` llama al terminar): retrato,
 * galería y fotos de paquetes y platillos copiadas al disco `ally-media` (falso) con rutas del estudio, sin tocar lo que el
 * aliado subió y sin romper la lista de verificación de publicación.
 */
final class DemoMediaTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('ally-media');
        Storage::fake('ally-documents'); // `DemoOfferSeeder` deja documentos de muestra en el disco privado.
        $this->seed(DemoDataSeeder::class);
    }

    public function test_cada_aliado_de_demostracion_tiene_retrato_y_galeria_de_stock_en_disco(): void
    {
        $disk = Storage::disk('ally-media');
        foreach (DemoMediaSeeder::MEDIA as $slug => $media) {
            $ally = $this->ally($slug);
            $userId = (string) $ally->user_id;

            $this->assertSame(DemoMediaSeeder::pathFor($userId, $slug, 'avatar', $media['avatar']), $ally->avatar_path, $slug);
            $this->assertMatchesRegularExpression('#^'.preg_quote($userId, '#').'/avatar-[0-9a-f-]{36}\.jpg$#', (string) $ally->avatar_path);

            $gallery = $this->gallery($ally);
            $this->assertSame(DemoMediaSeeder::galleryPathsFor($userId, $slug), $gallery, $slug);
            $this->assertGreaterThanOrEqual(3, count($gallery));
            foreach ([$ally->avatar_path, ...$gallery] as $path) {
                $this->assertTrue($disk->exists((string) $path), (string) $path);
                // Firma de un JPEG.
                $this->assertSame("\xFF\xD8\xFF", substr((string) $disk->get((string) $path), 0, 3), (string) $path);
            }
        }
    }

    public function test_los_perfiles_siguen_cumpliendo_la_lista_de_publicacion(): void
    {
        $rules = BusinessRules::defaults();
        foreach (DemoCatalog::allySlugs() as $slug) {
            $ally = $this->ally($slug);
            $candidate = new PublishCandidate(
                bio: Text::trim((string) $ally->bio_es),
                galleryPhotoCount: count($this->gallery($ally)),
                activePackageCount: DB::table('packages')->where('ally_id', $ally->id)->where('active', true)->count(),
                zoneCount: DB::table('ally_zones')->where('ally_id', $ally->id)->count(),
                hasPayoutAccount: DB::table('ally_private_details')->where('ally_id', $ally->id)->whereNotNull('clabe')->exists(),
                availabilityWindowCount: DB::table('availability_windows')->where('ally_id', $ally->id)->count(),
            );
            $this->assertSame([], PublishReadiness::evaluate($candidate, $rules), $slug);
            $this->assertNotNull($ally->published_at, $slug);
        }
    }

    public function test_cada_paquete_tiene_foto_y_algunos_platillos_tambien(): void
    {
        $this->assertSame(0, DB::table('packages')->whereNull('photo_path')->count());

        $dish = DB::table('dishes')->where('name_es', 'Tostada de atún con aguacate')->first(['ally_id', 'photo_path']);
        $this->assertNotNull($dish);
        $userId = (string) DB::table('ally_profiles')->where('id', $dish->ally_id)->value('user_id');
        $this->assertSame(DemoMediaSeeder::pathFor($userId, 'mariana-ortega', 'dish', 'galeria-2-tostada-atun.jpg'), $dish->photo_path);
        $this->assertTrue(Storage::disk('ally-media')->exists((string) $dish->photo_path));
        // Los platillos sin foto en el catálogo de demostración se quedan sin foto.
        $this->assertNull(DB::table('dishes')->where('name_es', 'Flan de coco')->value('photo_path'));
    }

    public function test_es_idempotente(): void
    {
        $snapshot = fn (): array => [
            DB::table('ally_profiles')->orderBy('slug')->get(['slug', 'avatar_path', 'gallery_paths'])->toArray(),
            DB::table('packages')->orderBy('id')->pluck('photo_path')->all(),
            DB::table('dishes')->orderBy('id')->pluck('photo_path')->all(),
            count(Storage::disk('ally-media')->allFiles()),
        ];
        $before = $snapshot();

        $this->seed(DemoMediaSeeder::class);

        $this->assertEquals($before, $snapshot());
    }

    public function test_no_toca_las_fotos_que_subio_el_aliado_y_llena_solo_lo_vacio(): void
    {
        // Diego subió su retrato y una foto propia a la galería; Lucía borró su retrato; Mariana volvió a la galería de relleno
        // y puso foto a un paquete.
        DB::table('ally_profiles')->where('slug', 'diego-salazar')->update([
            'avatar_path' => 'diego/avatar-propio.jpg',
            'gallery_paths' => json_encode(['diego/gallery-propia.jpg', ...DemoMedia::galleryPaths('diego-salazar')]),
        ]);
        DB::table('ally_profiles')->where('slug', 'lucia-andrade')->update(['avatar_path' => null]);
        DB::table('ally_profiles')->where('slug', 'mariana-ortega')->update([
            'gallery_paths' => json_encode(DemoMedia::galleryPaths('mariana-ortega')),
        ]);
        DB::table('packages')->where('name_es', 'Taquiza Gourmet')->update(['photo_path' => 'mariana/package-propia.jpg']);

        $this->seed(DemoMediaSeeder::class);

        $diego = $this->ally('diego-salazar');
        $this->assertSame('diego/avatar-propio.jpg', $diego->avatar_path);
        $this->assertSame(['diego/gallery-propia.jpg', ...DemoMedia::galleryPaths('diego-salazar')], $this->gallery($diego));

        $lucia = $this->ally('lucia-andrade');
        $this->assertSame(DemoMediaSeeder::pathFor((string) $lucia->user_id, 'lucia-andrade', 'avatar', 'retrato.jpg'), $lucia->avatar_path);

        $mariana = $this->ally('mariana-ortega');
        $this->assertSame(DemoMediaSeeder::galleryPathsFor((string) $mariana->user_id, 'mariana-ortega'), $this->gallery($mariana));
        $this->assertSame('mariana/package-propia.jpg', DB::table('packages')->where('name_es', 'Taquiza Gourmet')->value('photo_path'));
    }

    public function test_no_toca_un_perfil_real_que_use_el_slug_de_demostracion(): void
    {
        // El slug existe, pero el correo de la cuenta no es el de la demostración: no es nuestro perfil.
        DB::table('users')->where('email', 'alejandro@chefconnect.test')->update(['email' => 'alejandro.real@example.com']);
        DB::table('ally_profiles')->where('slug', 'alejandro-ruiz')->update(['avatar_path' => null]);

        $this->seed(DemoMediaSeeder::class);

        $this->assertNull($this->ally('alejandro-ruiz')->avatar_path);
    }

    public function test_se_niega_a_correr_fuera_de_desarrollo(): void
    {
        $this->app['env'] = 'production';
        $seeder = $this->app->make(DemoMediaSeeder::class);
        $seeder->setContainer($this->app);

        try {
            $seeder->__invoke();
            $this->fail('El seeder de fotos de demostración corrió en producción');
        } catch (RuntimeException $error) {
            $this->assertStringContainsString('APP_ENV=local', $error->getMessage());
        }
    }

    private function ally(string $slug): stdClass
    {
        $ally = DB::table('ally_profiles')->where('slug', $slug)->first();
        $this->assertInstanceOf(stdClass::class, $ally, $slug);

        return $ally;
    }

    /** @return list<string> */
    private function gallery(stdClass $ally): array
    {
        /** @var list<string> */
        return (array) json_decode((string) $ally->gallery_paths, true);
    }
}
