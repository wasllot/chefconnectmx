<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Infrastructure\Persistence\MySqlCatalogReader;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\World;

/**
 * Catálogo público de punta a punta (HTTP → `MySqlCatalogReader` → MySQL) con el escenario base (`World`): Mariana (chef con el
 * paquete VIP de 2 a 10 personas, $1,500/$1,300 por persona) y Diego (chef sin paquetes), ambos en Sayulita todos los días.
 */
final class CatalogEndpointsTest extends IntegrationTestCase
{
    private World $world;

    protected function setUp(): void
    {
        parent::setUp();

        if (! class_exists(MySqlCatalogReader::class)) {
            $this->markTestSkipped('MySqlCatalogReader todavía no existe (lo escribe el área de persistencia).');
        }
        $this->world = World::seed();
    }

    /**
     * @param  array<string, string|int>  $query
     * @return list<string>
     */
    private function slugs(array $query = []): array
    {
        $data = $this->getJson('/api/v1/catalog/allies?'.http_build_query($query))->assertOk()->json('data');
        $slugs = array_map(static fn (array $ally): string => $ally['slug'], $data);
        sort($slugs);

        return $slugs;
    }

    public function test_lista_aliados_publicados_con_su_rango_de_precios_en_centavos(): void
    {
        $data = $this->getJson('/api/v1/catalog/allies?type=chef&guests=6')->assertOk()->json('data');

        $this->assertCount(1, $data);
        $mariana = $data[0];
        $this->assertSame('mariana-ortega', $mariana['slug']);
        $this->assertSame($this->world->allyId, $mariana['id']);
        $this->assertSame('chef', $mariana['type']);
        $this->assertSame(['es' => 'Cocina de autor', 'en' => 'Signature cuisine'], $mariana['headline']);
        $this->assertSame(['from' => 130_000, 'to' => 150_000], $mariana['priceRange']);
        $this->assertSame(['sayulita'], array_column($mariana['zones'], 'slug'));
        $this->assertSame(['id', 'slug', 'type', 'displayName', 'headline', 'avatarPath', 'zones', 'cuisines', 'rating', 'priceRange', 'guestEstimate'], array_keys($mariana));
        // Total estimado para 6 invitados (P-01): escalón de 5 a 10 a $1,300 por persona, en centavos.
        $this->assertSame(['guests' => 6, 'from' => 780_000, 'to' => 780_000], $mariana['guestEstimate']);

        // Un aliado que deja de estar aprobado desaparece.
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['status' => 'pending']);
        $this->assertSame(['diego-salazar'], $this->slugs(['type' => 'chef']));
    }

    public function test_filtra_por_tipo_zona_invitados_y_fecha(): void
    {
        $this->assertSame([], $this->slugs(['type' => 'sommelier']));
        $this->assertSame(['diego-salazar', 'mariana-ortega'], $this->slugs(['zoneSlug' => 'sayulita']));
        $this->assertSame([], $this->slugs(['zoneSlug' => 'puerto-vallarta']));
        $this->assertSame(['mariana-ortega'], $this->slugs(['guests' => 10]));
        $this->assertSame([], $this->slugs(['guests' => 11]));
        $this->assertSame(['diego-salazar', 'mariana-ortega'], $this->slugs(['date' => '2027-02-09']));
        $this->assertSame(['diego-salazar'], $this->slugs(['excludeAllyId' => $this->world->allyId]));
    }

    public function test_el_perfil_publico_trae_paquetes_con_tiempos_y_escalones(): void
    {
        $profile = $this->getJson('/api/v1/catalog/allies/chef/mariana-ortega')->assertOk()->json('data');

        $this->assertSame('mariana-ortega', $profile['slug']);
        $this->assertCount(1, $profile['packages']);
        $package = $profile['packages'][0];
        $this->assertSame($this->world->packageId, $package['id']);
        $this->assertSame(['es' => 'Paquete VIP', 'en' => 'VIP Package'], $package['name']);
        $this->assertSame([
            ['minGuests' => 2, 'maxGuests' => 4, 'pricePerPerson' => 150_000],
            ['minGuests' => 5, 'maxGuests' => 10, 'pricePerPerson' => 130_000],
        ], $package['tiers']);
        $this->assertSame(['all_included', 'choose_n', 'choose_n'], array_column($package['courses'], 'mode'));
        $this->assertSame([], $profile['reviews']);
        $this->assertSame([], $profile['galleryPaths']);
        // Un paquete sin inclusiones declaradas se lee con el reparto estándar del chef.
        $this->assertSame(
            ['groceries', 'onsite_service', 'kitchen_cleanup', 'cooking_equipment'],
            array_column(array_filter($package['inclusions'], static fn (array $i): bool => $i['included']), 'item'),
        );
        $this->assertNull($package['inclusionsNote']);
        // El escenario base no tiene documentos, CURP, RFC, CLABE ni fecha de aprobación: no se afirma nada.
        $this->assertSame(['reviewedAt' => null, 'checks' => []], $profile['verification']);

        $this->getJson('/api/v1/catalog/allies/chef/no-existe')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->getJson('/api/v1/catalog/allies/sommelier/mariana-ortega')->assertNotFound();
    }

    public function test_slugs_zonas_y_cocinas(): void
    {
        $slugs = $this->getJson('/api/v1/catalog/slugs')->assertOk()->json('data');
        $this->assertEqualsCanonicalizing(['mariana-ortega', 'diego-salazar'], array_column($slugs, 'slug'));
        foreach ($slugs as $slug) {
            $this->assertSame('chef', $slug['type']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z$/', $slug['updatedAt']);
        }

        $zones = $this->getJson('/api/v1/catalog/zones')->assertOk()->json('data');
        $this->assertCount(6, $zones);
        $this->assertContains(['id' => $this->world->zoneId, 'slug' => 'sayulita', 'name' => 'Sayulita'], $zones);

        $cuisines = $this->getJson('/api/v1/catalog/cuisines')->assertOk()->json('data');
        $this->assertCount(9, $cuisines);
        $this->assertContains(['es' => 'Mariscos', 'en' => 'Seafood'], array_column($cuisines, 'name'));
    }
}
