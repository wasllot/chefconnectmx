<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\StudioCourse;
use App\Application\Ports\StudioDish;
use App\Application\Ports\StudioPackage;
use App\Application\Ports\StudioTier;
use App\Application\Ports\StudioView;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\DishCategory;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\PackageInclusion;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Pricing\PriceGuideline;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use App\Models\User;
use DateTimeImmutable;
use DateTimeZone;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Forma exacta del JSON de `GET /ally/studio` (sección «Serialización» de docs/API.md y tipos `StudioView`/`StudioReadiness` del
 * TS) con un panel en memoria que llena todos los campos: no depende de la base de datos ni del adaptador de MySQL.
 */
final class StudioSerializationTest extends TestCase
{
    private const USER_ID = '00000000-0000-4000-9000-000000000004';

    public function test_el_panel_y_la_lista_de_verificacion_tienen_todas_las_claves_del_ts_en_su_orden(): void
    {
        $this->app->instance(AllyStudioRepository::class, new InMemoryStudio(self::studioView()));
        Sanctum::actingAs((new User)->forceFill(['id' => self::USER_ID, 'role' => 'ally']));

        $response = $this->getJson('/api/v1/ally/studio')->assertOk();

        $response->assertExactJson(['data' => [
            'studio' => [
                'allyId' => 'ally-1',
                'userId' => self::USER_ID,
                'type' => 'mixologist',
                'slug' => 'diego-salazar',
                'displayName' => 'Diego Salazar',
                'status' => 'hidden',
                'publishedAt' => '2027-01-03T15:30:00.123Z',
                'reviewNote' => 'Oculto mientras revisamos un aviso',
                'sourceLocale' => 'en',
                'headline' => ['es' => 'Coctelería de autor', 'en' => 'Signature mixology'],
                'bio' => ['es' => 'Hola, soy Diego', 'en' => 'Hi'],
                'experienceYears' => 6,
                'languages' => ['Español', 'English'],
                'transport' => 'Auto propio',
                'certifications' => null,
                'specialConditions' => 'Sin vidrio junto a la alberca',
                'maxEventsPerWeek' => 4,
                'avatarPath' => 'user-4/avatar-1.png',
                'galleryPaths' => ['user-4/gallery-1.png'],
                'clabe' => '002010077777777771',
                'zoneIds' => ['zone-1'],
                'cuisineIds' => [],
                'dishes' => [
                    ['id' => 'dish-1', 'category' => 'drink', 'name' => ['es' => 'Margarita', 'en' => 'Margarita'], 'description' => ['es' => 'Clásica', 'en' => 'Classic'], 'photoPath' => null],
                    ['id' => 'dish-2', 'category' => 'wine', 'name' => ['es' => 'Rosado', 'en' => 'Rosé'], 'description' => ['es' => '', 'en' => ''], 'photoPath' => 'user-4/dish-2.jpg'],
                ],
                'packages' => [
                    [
                        'id' => 'pkg-1',
                        'position' => 0,
                        'name' => ['es' => 'Barra libre', 'en' => 'Open bar'],
                        'description' => ['es' => 'Cuatro horas', 'en' => 'Four hours'],
                        'pairing' => ['es' => '', 'en' => ''],
                        'includedEquipment' => ['es' => 'Barra móvil', 'en' => 'Mobile bar'],
                        'durationMinutes' => 240,
                        'minGuests' => 10,
                        'maxGuests' => 40,
                        'photoPath' => null,
                        'hasBookings' => true,
                        'courses' => [
                            ['position' => 1, 'name' => ['es' => 'Cócteles', 'en' => 'Cocktails'], 'mode' => 'choose_n', 'chooseCount' => 1, 'dishIds' => ['dish-1', 'dish-2']],
                        ],
                        'tiers' => [
                            ['minGuests' => 10, 'maxGuests' => 20, 'priceCents' => 95000],
                            ['minGuests' => 21, 'maxGuests' => 40, 'priceCents' => 85000],
                        ],
                        'inclusions' => [
                            ['item' => 'groceries', 'included' => false],
                            ['item' => 'onsite_service', 'included' => false],
                            ['item' => 'kitchen_cleanup', 'included' => false],
                            ['item' => 'cooking_equipment', 'included' => false],
                            ['item' => 'tableware', 'included' => true],
                            ['item' => 'beverages', 'included' => true],
                            ['item' => 'serving_staff', 'included' => false],
                            ['item' => 'gratuity', 'included' => false],
                            ['item' => 'vat', 'included' => false],
                        ],
                        'inclusionsNote' => ['es' => 'Hielo incluido', 'en' => 'Ice included'],
                    ],
                    [
                        'id' => 'pkg-2',
                        'position' => 1,
                        'name' => ['es' => 'Cata', 'en' => 'Tasting'],
                        'description' => ['es' => '', 'en' => ''],
                        'pairing' => ['es' => 'Quesos', 'en' => 'Cheese'],
                        'includedEquipment' => ['es' => '', 'en' => ''],
                        'durationMinutes' => 120,
                        'minGuests' => 2,
                        'maxGuests' => 8,
                        'photoPath' => 'user-4/pkg-2.webp',
                        'hasBookings' => false,
                        'courses' => [
                            ['position' => 1, 'name' => ['es' => 'Vinos', 'en' => 'Wines'], 'mode' => 'all_included', 'chooseCount' => null, 'dishIds' => []],
                        ],
                        'tiers' => [['minGuests' => 2, 'maxGuests' => 8, 'priceCents' => 120000]],
                        'inclusions' => [
                            ['item' => 'groceries', 'included' => false],
                            ['item' => 'onsite_service', 'included' => false],
                            ['item' => 'kitchen_cleanup', 'included' => false],
                            ['item' => 'cooking_equipment', 'included' => false],
                            ['item' => 'tableware', 'included' => false],
                            ['item' => 'beverages', 'included' => false],
                            ['item' => 'serving_staff', 'included' => false],
                            ['item' => 'gratuity', 'included' => false],
                            ['item' => 'vat', 'included' => false],
                        ],
                        'inclusionsNote' => ['es' => '', 'en' => ''],
                    ],
                ],
                'windows' => [['isoWeekday' => 5, 'startMinute' => 1080, 'endMinute' => 1440]],
                'blockedDates' => ['2027-02-14'],
                'guidelines' => [['allyType' => 'mixologist', 'packageKind' => 'bar', 'suggestedMin' => 50000, 'suggestedMax' => 90000]],
            ],
            // La biografía que cuenta es la del idioma de origen ("Hi": 1 palabra); "Cata" tiene un tiempo sin platillos.
            'readiness' => [
                'issues' => ['bio_too_short', 'missing_gallery_photos', 'package_count_out_of_range'],
                'invalidPackages' => ['pkg-2'],
                'ready' => false,
            ],
        ]]);

        $this->assertSame(['studio', 'readiness'], array_keys($response->json('data')));
        $this->assertSame([
            'allyId', 'userId', 'type', 'slug', 'displayName', 'status', 'publishedAt', 'reviewNote', 'sourceLocale', 'headline',
            'bio', 'experienceYears', 'languages', 'transport', 'certifications', 'specialConditions', 'maxEventsPerWeek',
            'avatarPath', 'galleryPaths', 'clabe', 'zoneIds', 'cuisineIds', 'dishes', 'packages', 'windows', 'blockedDates',
            'guidelines',
        ], array_keys($response->json('data.studio')));
        $this->assertSame(
            ['id', 'position', 'name', 'description', 'pairing', 'includedEquipment', 'durationMinutes', 'minGuests', 'maxGuests',
                'photoPath', 'hasBookings', 'courses', 'tiers', 'inclusions', 'inclusionsNote'],
            array_keys($response->json('data.studio.packages.0')),
        );
        $this->assertSame(['issues', 'invalidPackages', 'ready'], array_keys($response->json('data.readiness')));

        $json = (string) $response->getContent();
        // Listas vacías como arreglos (nunca objetos), dinero en centavos enteros.
        $this->assertStringContainsString('"cuisineIds":[]', $json);
        $this->assertStringContainsString('"dishIds":[]', $json);
        $this->assertStringContainsString('"priceCents":95000', $json);
        $this->assertStringContainsString('"suggestedMin":50000', $json);
    }

    private static function studioView(): StudioView
    {
        return new StudioView(
            allyId: 'ally-1',
            userId: self::USER_ID,
            type: AllyType::Mixologist,
            slug: 'diego-salazar',
            displayName: 'Diego Salazar',
            status: AllyStatus::Hidden,
            // Hora de México: se presenta en UTC con milisegundos.
            publishedAt: new DateTimeImmutable('2027-01-03 09:30:00.123', new DateTimeZone('America/Mexico_City')),
            reviewNote: 'Oculto mientras revisamos un aviso',
            sourceLocale: Locale::En,
            headline: new LocalizedText('Coctelería de autor', 'Signature mixology'),
            bio: new LocalizedText('Hola, soy Diego', 'Hi'),
            experienceYears: 6,
            languages: ['Español', 'English'],
            transport: 'Auto propio',
            certifications: null,
            specialConditions: 'Sin vidrio junto a la alberca',
            maxEventsPerWeek: 4,
            avatarPath: 'user-4/avatar-1.png',
            galleryPaths: ['user-4/gallery-1.png'],
            clabe: '002010077777777771',
            zoneIds: ['zone-1'],
            cuisineIds: [],
            dishes: [
                new StudioDish('dish-1', DishCategory::Drink, new LocalizedText('Margarita', 'Margarita'), new LocalizedText('Clásica', 'Classic'), null),
                new StudioDish('dish-2', DishCategory::Wine, new LocalizedText('Rosado', 'Rosé'), new LocalizedText('', ''), 'user-4/dish-2.jpg'),
            ],
            packages: [
                new StudioPackage(
                    id: 'pkg-1',
                    position: 0,
                    name: new LocalizedText('Barra libre', 'Open bar'),
                    description: new LocalizedText('Cuatro horas', 'Four hours'),
                    pairing: new LocalizedText('', ''),
                    includedEquipment: new LocalizedText('Barra móvil', 'Mobile bar'),
                    durationMinutes: 240,
                    minGuests: 10,
                    maxGuests: 40,
                    photoPath: null,
                    hasBookings: true,
                    courses: [new StudioCourse(1, new LocalizedText('Cócteles', 'Cocktails'), CourseMode::ChooseN, 1, ['dish-1', 'dish-2'])],
                    tiers: [new StudioTier(10, 20, 95_000), new StudioTier(21, 40, 85_000)],
                    inclusions: new PackageInclusions([PackageInclusion::Beverages, PackageInclusion::Tableware]),
                    inclusionsNote: new LocalizedText('Hielo incluido', 'Ice included'),
                ),
                new StudioPackage(
                    id: 'pkg-2',
                    position: 1,
                    name: new LocalizedText('Cata', 'Tasting'),
                    description: new LocalizedText('', ''),
                    pairing: new LocalizedText('Quesos', 'Cheese'),
                    includedEquipment: new LocalizedText('', ''),
                    durationMinutes: 120,
                    minGuests: 2,
                    maxGuests: 8,
                    photoPath: 'user-4/pkg-2.webp',
                    hasBookings: false,
                    courses: [new StudioCourse(1, new LocalizedText('Vinos', 'Wines'), CourseMode::AllIncluded, null, [])],
                    tiers: [new StudioTier(2, 8, 120_000)],
                ),
            ],
            windows: [new WeeklyWindow(5, 1080, 1440)],
            blockedDates: ['2027-02-14'],
            guidelines: [new PriceGuideline(AllyType::Mixologist, 'bar', Money::fromCents(50_000), Money::fromCents(90_000))],
        );
    }
}
