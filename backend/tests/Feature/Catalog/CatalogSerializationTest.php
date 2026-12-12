<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\AllyProfileView;
use App\Application\ReadModels\CatalogFilters;
use App\Application\ReadModels\CatalogReader;
use App\Application\ReadModels\CourseView;
use App\Application\ReadModels\CuisineSummary;
use App\Application\ReadModels\DishView;
use App\Application\ReadModels\GuestEstimate;
use App\Application\ReadModels\PackageView;
use App\Application\ReadModels\ProfileVerification;
use App\Application\ReadModels\PublicSlug;
use App\Application\ReadModels\RatingSummary;
use App\Application\ReadModels\ReviewView;
use App\Application\ReadModels\ZoneSummary;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\DishCategory;
use App\Domain\Ally\VerificationCheck;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\PackageInclusion;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Pricing\PriceRange;
use App\Domain\Pricing\PriceTier;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use DateTimeZone;
use Tests\TestCase;

/**
 * Forma exacta del JSON del catálogo (sección «Serialización» de docs/API.md) y lectura de los filtros, con un lector en
 * memoria: no depende de la base de datos ni del adaptador de MySQL.
 */
final class CatalogSerializationTest extends TestCase
{
    private FakeCatalogReader $catalog;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalog = new FakeCatalogReader;
        $this->app->instance(CatalogReader::class, $this->catalog);
    }

    private static function zone(): ZoneSummary
    {
        return new ZoneSummary('zone-1', 'sayulita', 'Sayulita');
    }

    private static function cuisine(): CuisineSummary
    {
        return new CuisineSummary('cuisine-1', 'mariscos', new LocalizedText('Mariscos', 'Seafood'));
    }

    private static function card(): AllyListItem
    {
        return new AllyListItem(
            id: 'ally-1',
            slug: 'mariana-ortega',
            type: AllyType::Chef,
            displayName: 'Mariana Ortega',
            headline: new LocalizedText('Cocina de autor', 'Signature cuisine'),
            avatarPath: null,
            zones: [self::zone()],
            cuisines: [self::cuisine()],
            rating: new RatingSummary(4.5, 2),
            priceRange: new PriceRange(Money::fromCents(130_000), Money::fromCents(150_000)),
        );
    }

    private static function profile(): AllyProfileView
    {
        return new AllyProfileView(
            id: 'ally-1',
            slug: 'mariana-ortega',
            type: AllyType::Chef,
            displayName: 'Mariana Ortega',
            headline: new LocalizedText('Cocina de autor', 'Signature cuisine'),
            avatarPath: 'demo/mariana-ortega/avatar.png',
            zones: [self::zone()],
            cuisines: [self::cuisine()],
            rating: null,
            priceRange: null,
            bio: new LocalizedText('Biografía', 'Bio'),
            experienceYears: 12,
            languages: ['Español', 'English'],
            galleryPaths: ['demo/mariana-ortega/gallery-1.png'],
            packages: [new PackageView(
                id: 'pkg-1',
                name: new LocalizedText('Paquete VIP', 'VIP Package'),
                description: new LocalizedText('Tres tiempos', 'Three courses'),
                pairing: null,
                includedEquipment: new LocalizedText('Equipo', 'Equipment'),
                durationMinutes: 180,
                minGuests: 2,
                maxGuests: 10,
                photoPath: null,
                courses: [new CourseView(
                    id: 'course-1',
                    position: 1,
                    name: new LocalizedText('Plato fuerte', 'Main'),
                    mode: CourseMode::ChooseN,
                    chooseCount: 1,
                    dishes: [new DishView('dish-1', DishCategory::Main, new LocalizedText('Pescado', 'Fish'), new LocalizedText('', ''), null)],
                )],
                tiers: [new PriceTier(2, 4, Money::fromCents(150_000)), new PriceTier(5, 10, Money::fromCents(130_000))],
                inclusions: new PackageInclusions([PackageInclusion::Groceries, PackageInclusion::KitchenCleanup]),
                inclusionsNote: new LocalizedText('Vajilla para 8', 'Tableware for 8'),
            )],
            reviews: [new ReviewView(
                rating: 5,
                comment: null,
                reviewerName: 'Sofía H.',
                // Hora de México: se presenta en UTC.
                createdAt: new DateTimeImmutable('2027-01-03 09:30:00.123', new DateTimeZone('America/Mexico_City')),
            )],
            verification: new ProfileVerification(
                reviewedAt: new DateTimeImmutable('2026-11-20T17:05:00.250Z'),
                checks: [VerificationCheck::Identity, VerificationCheck::PayoutAccount],
            ),
        );
    }

    public function test_la_tarjeta_del_catalogo_tiene_todas_las_claves_en_el_orden_del_ts(): void
    {
        $this->catalog->allies = [self::card()];

        $response = $this->getJson('/api/v1/catalog/allies')->assertOk();

        $response->assertExactJson(['data' => [[
            'id' => 'ally-1',
            'slug' => 'mariana-ortega',
            'type' => 'chef',
            'displayName' => 'Mariana Ortega',
            'headline' => ['es' => 'Cocina de autor', 'en' => 'Signature cuisine'],
            'avatarPath' => null,
            'zones' => [['id' => 'zone-1', 'slug' => 'sayulita', 'name' => 'Sayulita']],
            'cuisines' => [['id' => 'cuisine-1', 'slug' => 'mariscos', 'name' => ['es' => 'Mariscos', 'en' => 'Seafood']]],
            'rating' => ['average' => 4.5, 'count' => 2],
            'priceRange' => ['from' => 130000, 'to' => 150000],
            'guestEstimate' => null,
        ]]]);
        $this->assertSame(
            ['id', 'slug', 'type', 'displayName', 'headline', 'avatarPath', 'zones', 'cuisines', 'rating', 'priceRange', 'guestEstimate'],
            array_keys($response->json('data.0')),
        );
        // El dinero viaja en centavos enteros (nunca "1300.00").
        $this->assertStringContainsString('"priceRange":{"from":130000,"to":150000}', (string) $response->getContent());
    }

    public function test_con_invitados_la_tarjeta_trae_el_total_estimado_en_centavos(): void
    {
        $card = self::card();
        $this->catalog->allies = [new AllyListItem(
            id: $card->id,
            slug: $card->slug,
            type: $card->type,
            displayName: $card->displayName,
            headline: $card->headline,
            avatarPath: $card->avatarPath,
            zones: $card->zones,
            cuisines: $card->cuisines,
            rating: $card->rating,
            priceRange: $card->priceRange,
            guestEstimate: new GuestEstimate(6, Money::fromCents(780_000), Money::fromCents(900_000)),
        )];

        $response = $this->getJson('/api/v1/catalog/allies?guests=6')->assertOk();

        $response->assertJsonPath('data.0.guestEstimate', ['guests' => 6, 'from' => 780000, 'to' => 900000]);
        $this->assertStringContainsString('"guestEstimate":{"guests":6,"from":780000,"to":900000}', (string) $response->getContent());
    }

    public function test_sin_resultados_es_una_lista_vacia(): void
    {
        $this->getJson('/api/v1/catalog/allies')->assertOk()->assertExactJson(['data' => []]);
        $this->assertStringContainsString('"data":[]', (string) $this->getJson('/api/v1/catalog/allies')->getContent());
    }

    public function test_el_perfil_publico_lleva_la_tarjeta_mas_biografia_galeria_paquetes_y_resenas(): void
    {
        $this->catalog->profiles['chef/mariana-ortega'] = self::profile();

        $response = $this->getJson('/api/v1/catalog/allies/chef/mariana-ortega')->assertOk();

        $this->assertSame(
            ['id', 'slug', 'type', 'displayName', 'headline', 'avatarPath', 'zones', 'cuisines', 'rating', 'priceRange',
                'guestEstimate', 'bio', 'experienceYears', 'languages', 'galleryPaths', 'packages', 'reviews', 'verification'],
            array_keys($response->json('data')),
        );
        $response->assertJsonPath('data.rating', null)
            ->assertJsonPath('data.priceRange', null)
            ->assertJsonPath('data.avatarPath', 'demo/mariana-ortega/avatar.png')
            ->assertJsonPath('data.bio', ['es' => 'Biografía', 'en' => 'Bio'])
            ->assertJsonPath('data.experienceYears', 12)
            ->assertJsonPath('data.languages', ['Español', 'English'])
            ->assertJsonPath('data.galleryPaths', ['demo/mariana-ortega/gallery-1.png'])
            ->assertJsonPath('data.guestEstimate', null)
            // Qué se verificó: fecha de revisión en UTC y solo los puntos con evidencia, nunca el dato.
            ->assertJsonPath('data.verification', [
                'reviewedAt' => '2026-11-20T17:05:00.250Z',
                'checks' => ['identity', 'payout_account'],
            ]);

        $this->assertSame([
            'id' => 'pkg-1',
            'name' => ['es' => 'Paquete VIP', 'en' => 'VIP Package'],
            'description' => ['es' => 'Tres tiempos', 'en' => 'Three courses'],
            'pairing' => null,
            'includedEquipment' => ['es' => 'Equipo', 'en' => 'Equipment'],
            'durationMinutes' => 180,
            'minGuests' => 2,
            'maxGuests' => 10,
            'photoPath' => null,
            'courses' => [[
                'id' => 'course-1',
                'position' => 1,
                'name' => ['es' => 'Plato fuerte', 'en' => 'Main'],
                'mode' => 'choose_n',
                'chooseCount' => 1,
                'dishes' => [[
                    'id' => 'dish-1',
                    'category' => 'main',
                    'name' => ['es' => 'Pescado', 'en' => 'Fish'],
                    'description' => ['es' => '', 'en' => ''],
                    'photoPath' => null,
                ]],
            ]],
            'tiers' => [
                ['minGuests' => 2, 'maxGuests' => 4, 'pricePerPerson' => 150000],
                ['minGuests' => 5, 'maxGuests' => 10, 'pricePerPerson' => 130000],
            ],
            // «Qué incluye / qué no»: la lista cerrada completa, en orden, con su valor.
            'inclusions' => [
                ['item' => 'groceries', 'included' => true],
                ['item' => 'onsite_service', 'included' => false],
                ['item' => 'kitchen_cleanup', 'included' => true],
                ['item' => 'cooking_equipment', 'included' => false],
                ['item' => 'tableware', 'included' => false],
                ['item' => 'beverages', 'included' => false],
                ['item' => 'serving_staff', 'included' => false],
                ['item' => 'gratuity', 'included' => false],
                ['item' => 'vat', 'included' => false],
            ],
            'inclusionsNote' => ['es' => 'Vajilla para 8', 'en' => 'Tableware for 8'],
        ], $response->json('data.packages.0'));

        $this->assertSame(
            [['rating' => 5, 'comment' => null, 'reviewerName' => 'Sofía H.', 'createdAt' => '2027-01-03T15:30:00.123Z']],
            $response->json('data.reviews'),
        );
    }

    public function test_el_perfil_acepta_el_segmento_de_url_en_espanol_y_responde_404_si_no_existe(): void
    {
        $this->assertSame('not_found', $this->getJson('/api/v1/catalog/allies/mixologo/diego-salazar')->assertNotFound()->json('error.code'));
        $this->assertSame(['mixologist/diego-salazar'], $this->catalog->profileLookups);

        // Un tipo que no existe ni se consulta.
        $this->getJson('/api/v1/catalog/allies/pastelero/diego-salazar')->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->assertCount(1, $this->catalog->profileLookups);
    }

    public function test_slugs_zonas_y_cocinas(): void
    {
        $this->catalog->slugs = [new PublicSlug(AllyType::Sommelier, 'lucia-andrade', new DateTimeImmutable('2027-01-10T18:00:00Z'))];
        $this->catalog->zones = [self::zone()];
        $this->catalog->cuisines = [self::cuisine()];

        $this->getJson('/api/v1/catalog/slugs')->assertOk()->assertExactJson(['data' => [
            ['type' => 'sommelier', 'slug' => 'lucia-andrade', 'updatedAt' => '2027-01-10T18:00:00.000Z'],
        ]]);
        $this->getJson('/api/v1/catalog/zones')->assertOk()->assertExactJson(['data' => [
            ['id' => 'zone-1', 'slug' => 'sayulita', 'name' => 'Sayulita'],
        ]]);
        $this->getJson('/api/v1/catalog/cuisines')->assertOk()->assertExactJson(['data' => [
            ['id' => 'cuisine-1', 'slug' => 'mariscos', 'name' => ['es' => 'Mariscos', 'en' => 'Seafood']],
        ]]);
    }

    public function test_lee_los_filtros_de_la_url_con_sus_tipos(): void
    {
        $this->getJson('/api/v1/catalog/allies')->assertOk();
        $this->assertEquals(new CatalogFilters, $this->catalog->lastFilters);

        $query = http_build_query([
            'type' => 'mixologist',
            'zoneSlug' => 'sayulita',
            'cuisineSlug' => 'cocteleria',
            'guests' => '6',
            'date' => '2027-02-09',
            'minPricePerPerson' => '50000',
            'maxPricePerPerson' => '120000',
            'excludeAllyId' => '00000000-0000-4000-9000-000000000010',
            'limit' => '24',
            'offset' => '48',
        ]);
        $this->getJson('/api/v1/catalog/allies?'.$query)->assertOk();

        $this->assertEquals(new CatalogFilters(
            type: AllyType::Mixologist,
            zoneSlug: 'sayulita',
            cuisineSlug: 'cocteleria',
            guests: 6,
            date: '2027-02-09',
            minPricePerPerson: Money::fromCents(50_000),
            maxPricePerPerson: Money::fromCents(120_000),
            excludeAllyId: '00000000-0000-4000-9000-000000000010',
            limit: 24,
            offset: 48,
        ), $this->catalog->lastFilters);
        $this->assertSame(6, $this->catalog->lastFilters?->guests);

        // Un parámetro vacío es "sin filtro".
        $this->getJson('/api/v1/catalog/allies?type=&guests=')->assertOk();
        $this->assertEquals(new CatalogFilters, $this->catalog->lastFilters);
    }

    public function test_rechaza_filtros_mal_formados(): void
    {
        foreach ([
            'type' => 'pastelero',
            'guests' => 'seis',
            'date' => '2027-02-30',
            'minPricePerPerson' => '1300.50',
            'maxPricePerPerson' => '-1',
            'excludeAllyId' => 'no-es-un-uuid',
            'limit' => '1000',
            'offset' => '-5',
        ] as $field => $value) {
            $response = $this->getJson('/api/v1/catalog/allies?'.http_build_query([$field => $value]));
            $response->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
            $this->assertSame([$field], array_keys($response->json('error.details.fields')), $field);
        }
        $this->assertNull($this->catalog->lastFilters);
    }
}
