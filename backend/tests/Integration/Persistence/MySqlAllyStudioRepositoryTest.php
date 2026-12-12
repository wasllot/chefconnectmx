<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\DishDraft;
use App\Application\Ports\PackageDraft;
use App\Application\Ports\PackageDraftCourse;
use App\Application\Ports\ProfilePatch;
use App\Application\Ports\StudioTier;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\DishCategory;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Infrastructure\Persistence\MySqlAllyStudioRepository;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * `MySqlAllyStudioRepository`: la vista del panel del aliado y todo lo que escribe (perfil, CLABE cifrada, platillos, paquetes
 * versionados, disponibilidad y fotos). El comportamiento esperado es el de `tests/integration/ally-studio.test.ts`.
 */
final class MySqlAllyStudioRepositoryTest extends IntegrationTestCase
{
    use BackOfficeFixtures;

    private const CLABE = '002010077777777771';

    private World $world;

    private AllyStudioRepository $studio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        $this->studio = $this->app->make(AllyStudioRepository::class);
    }

    public function test_el_proveedor_enlaza_el_adaptador_de_mysql(): void
    {
        $this->assertInstanceOf(MySqlAllyStudioRepository::class, $this->studio);
    }

    public function test_devuelve_null_si_el_usuario_no_tiene_perfil_de_aliado(): void
    {
        $this->assertNull($this->studio->getByUserId($this->world->dinerId));
    }

    public function test_arma_la_vista_completa_del_estudio(): void
    {
        $w = $this->world;
        $cuisineId = (string) DB::table('cuisines')->where('slug', 'mariscos')->value('id');
        DB::table('ally_cuisines')->insert(['ally_id' => $w->allyId, 'cuisine_id' => $cuisineId]);
        DB::table('price_guidelines')->insert([
            ['id' => $this->fixtureId(), 'ally_type' => 'chef', 'package_kind' => 'tasting', 'suggested_min_cents' => 120_000, 'suggested_max_cents' => 250_000],
            ['id' => $this->fixtureId(), 'ally_type' => 'mixologist', 'package_kind' => 'bar', 'suggested_min_cents' => 50_000, 'suggested_max_cents' => 90_000],
        ]);
        DB::table('availability_blocks')->insert([
            ['ally_id' => $w->allyId, 'blocked_on' => '2027-02-14', 'reason' => null],
            ['ally_id' => $w->allyId, 'blocked_on' => '2027-01-31', 'reason' => 'Vacaciones'],
        ]);
        // Un platillo archivado no aparece en el panel.
        DB::table('dishes')->insert([
            'id' => $this->fixtureId(), 'ally_id' => $w->allyId, 'category' => 'main', 'name_es' => 'Viejo', 'name_en' => 'Old',
            'description_es' => '', 'description_en' => '', 'photo_path' => null, 'active' => false,
            'created_at' => Sql::dateTime(Time::now()), 'updated_at' => Sql::dateTime(Time::now()),
        ]);
        $this->insertBooking($w, 'confirmed', Time::daysFromNow(20));
        $this->studio->setPayoutAccount($w->allyId, self::CLABE);

        $view = $this->studio->getByUserId($w->allyUserId);

        $this->assertNotNull($view);
        $this->assertSame($w->allyId, $view->allyId);
        $this->assertSame($w->allyUserId, $view->userId);
        $this->assertSame(AllyType::Chef, $view->type);
        $this->assertSame('mariana-ortega', $view->slug);
        $this->assertSame('Mariana Ortega', $view->displayName);
        $this->assertSame(AllyStatus::Approved, $view->status);
        $this->assertEquals(Time::now(), $view->publishedAt);
        $this->assertNull($view->reviewNote);
        $this->assertSame(Locale::Es, $view->sourceLocale);
        $this->assertEquals(new LocalizedText('Cocina de autor', 'Signature cuisine'), $view->headline);
        $this->assertSame(8, $view->experienceYears);
        $this->assertSame([], $view->languages);
        $this->assertSame(5, $view->maxEventsPerWeek);
        $this->assertSame([], $view->galleryPaths);
        $this->assertSame(self::CLABE, $view->clabe);
        $this->assertSame([$w->zoneId], $view->zoneIds);
        $this->assertSame([$cuisineId], $view->cuisineIds);

        $this->assertCount(5, $view->dishes);
        $this->assertSame(
            ['Ceviche de la bahía', 'Pescado zarandeado', 'Filete con mole', 'Flan de coco', 'Pay de limón'],
            array_map(static fn ($d): string => $d->name->es, $view->dishes),
        );
        $this->assertSame(DishCategory::Starter, $view->dishes[0]->category);

        $this->assertCount(1, $view->packages);
        $package = $view->packages[0];
        $this->assertSame($w->packageId, $package->id);
        $this->assertSame(0, $package->position);
        $this->assertSame('Paquete VIP', $package->name->es);
        $this->assertEquals(new LocalizedText('', ''), $package->pairing);
        $this->assertEquals(new LocalizedText('', ''), $package->includedEquipment);
        $this->assertSame([180, 2, 10], [$package->durationMinutes, $package->minGuests, $package->maxGuests]);
        $this->assertTrue($package->hasBookings);
        $this->assertSame([1, 2, 3], array_map(static fn ($c): int => $c->position, $package->courses));
        $this->assertSame(CourseMode::AllIncluded, $package->courses[0]->mode);
        $this->assertNull($package->courses[0]->chooseCount);
        $this->assertSame(CourseMode::ChooseN, $package->courses[1]->mode);
        $this->assertSame(1, $package->courses[1]->chooseCount);
        $this->assertEqualsCanonicalizing($w->mainDishIds, $package->courses[1]->dishIds);
        $this->assertEqualsCanonicalizing($w->dessertDishIds, $package->courses[2]->dishIds);
        $this->assertEquals(
            [new StudioTier(2, 4, 150_000), new StudioTier(5, 10, 130_000)],
            $package->tiers,
        );

        $this->assertCount(7, $view->windows);
        $this->assertEquals(new WeeklyWindow(1, 600, 1440), $view->windows[0]);
        $this->assertSame(range(1, 7), array_map(static fn (WeeklyWindow $x): int => $x->isoWeekday, $view->windows));
        $this->assertSame(['2027-01-31', '2027-02-14'], $view->blockedDates);

        // Solo las guías de precio de su tipo de aliado.
        $this->assertCount(1, $view->guidelines);
        $this->assertSame(AllyType::Chef, $view->guidelines[0]->allyType);
        $this->assertSame('tasting', $view->guidelines[0]->packageKind);
        $this->assertSame(120_000, $view->guidelines[0]->suggestedMin->cents);
        $this->assertSame(250_000, $view->guidelines[0]->suggestedMax->cents);
    }

    public function test_actualiza_el_perfil_y_su_fecha_de_modificacion(): void
    {
        $this->clock->advanceHours(2);
        $this->studio->updateProfile($this->world->allyId, new ProfilePatch(
            sourceLocale: Locale::En,
            headline: new LocalizedText('Mariscos del Pacífico', 'Pacific seafood'),
            bio: new LocalizedText('Quince años en la bahía.', 'Fifteen years in the bay.'),
            languages: ['es', 'en'],
            transport: 'Auto propio',
            certifications: 'Distintivo H',
            specialConditions: 'Cocina con gas',
            maxEventsPerWeek: 3,
        ));

        $view = $this->studio->getByUserId($this->world->allyUserId);
        $this->assertNotNull($view);
        $this->assertSame(Locale::En, $view->sourceLocale);
        $this->assertEquals(new LocalizedText('Mariscos del Pacífico', 'Pacific seafood'), $view->headline);
        $this->assertEquals(new LocalizedText('Quince años en la bahía.', 'Fifteen years in the bay.'), $view->bio);
        $this->assertSame(['es', 'en'], $view->languages);
        $this->assertSame(['Auto propio', 'Distintivo H', 'Cocina con gas', 3], [
            $view->transport, $view->certifications, $view->specialConditions, $view->maxEventsPerWeek,
        ]);
        $this->assertSame(
            Sql::dateTime($this->clock->now()),
            Sql::dateTime(Sql::requireDate(DB::table('ally_profiles')->where('id', $this->world->allyId)->value('updated_at'))),
        );
    }

    public function test_reemplaza_las_zonas_y_las_cocinas(): void
    {
        $zones = DB::table('zones')->whereIn('slug', ['bucerias', 'punta-de-mita'])->orderBy('slug')->pluck('id')->all();
        $cuisine = (string) DB::table('cuisines')->where('slug', 'mexicana')->value('id');

        $this->studio->setZones($this->world->allyId, array_map('strval', $zones));
        $this->studio->setCuisines($this->world->allyId, [$cuisine]);
        $view = $this->studio->getByUserId($this->world->allyUserId);
        $this->assertNotNull($view);
        $this->assertEqualsCanonicalizing($zones, $view->zoneIds);
        $this->assertSame([$cuisine], $view->cuisineIds);

        $this->studio->setZones($this->world->allyId, [$this->world->zoneId]);
        $this->studio->setCuisines($this->world->allyId, []);
        $view = $this->studio->getByUserId($this->world->allyUserId);
        $this->assertNotNull($view);
        $this->assertSame([$this->world->zoneId], $view->zoneIds);
        $this->assertSame([], $view->cuisineIds);
        // La otra aliada no se toca.
        $this->assertSame(1, DB::table('ally_zones')->where('ally_id', $this->world->otherAllyId)->count());
    }

    public function test_la_clabe_se_guarda_cifrada_y_se_lee_en_claro(): void
    {
        $encrypter = $this->app->make(Encrypter::class);
        // Si ya había CURP/RFC (de la solicitud), guardar la CLABE no los toca.
        DB::table('ally_private_details')->insert([
            'ally_id' => $this->world->allyId,
            'curp' => $encrypter->encryptString('OEMM900101MJCRRR09'),
            'rfc' => null,
            'clabe' => null,
            'updated_at' => Sql::dateTime(Time::now()),
        ]);

        $this->studio->setPayoutAccount($this->world->allyId, self::CLABE);

        $stored = DB::table('ally_private_details')->where('ally_id', $this->world->allyId)->first();
        $this->assertNotNull($stored);
        $this->assertIsString($stored->clabe);
        $this->assertStringNotContainsString(self::CLABE, $stored->clabe);
        $this->assertSame(self::CLABE, $encrypter->decryptString($stored->clabe));
        $this->assertSame('OEMM900101MJCRRR09', $encrypter->decryptString((string) $stored->curp));
        $this->assertSame(self::CLABE, $this->studio->getByUserId($this->world->allyUserId)?->clabe);

        // La otra aliada no tenía fila: se crea.
        $this->studio->setPayoutAccount($this->world->otherAllyId, '012180001234567897');
        $this->assertSame('012180001234567897', $this->studio->getByUserId($this->world->otherAllyUserId)?->clabe);
        $this->studio->setPayoutAccount($this->world->otherAllyId, self::CLABE);
        $this->assertSame(self::CLABE, $this->studio->getByUserId($this->world->otherAllyUserId)?->clabe);
    }

    public function test_una_clabe_que_no_se_puede_descifrar_sale_como_null_y_queda_registrada(): void
    {
        DB::table('ally_private_details')->insert([
            'ally_id' => $this->world->allyId, 'curp' => null, 'rfc' => null, 'clabe' => self::CLABE,
            'updated_at' => Sql::dateTime(Time::now()),
        ]);

        $view = $this->studio->getByUserId($this->world->allyUserId);

        $this->assertNotNull($view);
        $this->assertNull($view->clabe);
        $this->assertTrue($this->logger->has('error', 'clabe'));
        $this->assertStringNotContainsString(self::CLABE, json_encode($this->logger->entries, JSON_THROW_ON_ERROR));
    }

    public function test_crea_y_edita_platillos_solo_del_propio_aliado(): void
    {
        $w = $this->world;
        $draft = new DishDraft(null, DishCategory::Starter, new LocalizedText('Aguachile', 'Aguachile'), new LocalizedText('Verde', 'Green'), 'dishes/a.jpg');

        $id = $this->studio->upsertDish($w->allyId, $draft, '00000000-0000-4000-b000-000000000001');
        $this->assertSame('00000000-0000-4000-b000-000000000001', $id);
        $row = DB::table('dishes')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame(['starter', 'dishes/a.jpg', 1], [$row->category, $row->photo_path, (int) $row->active]);
        $this->assertSame(Sql::dateTime(Time::now()), Sql::dateTime(Sql::requireDate($row->created_at)));

        // Editar sin la foto (null) conserva la anterior; guardar sin cambios sigue siendo "encontrado".
        $edit = new DishDraft($id, DishCategory::Main, new LocalizedText('Aguachile negro', 'Black aguachile'), new LocalizedText('Picante', 'Spicy'));
        $edited = $this->studio->upsertDish($w->allyId, $edit, 'unused');
        $unchanged = $this->studio->upsertDish($w->allyId, $edit, 'unused');
        $this->assertSame([$id, $id], [$edited, $unchanged]);
        $row = DB::table('dishes')->where('id', $id)->first();
        $this->assertNotNull($row);
        $this->assertSame(['main', 'Aguachile negro', 'Black aguachile', 'dishes/a.jpg'], [$row->category, $row->name_es, $row->name_en, $row->photo_path]);

        // Otro aliado no puede editarlo; tampoco se edita un platillo archivado.
        $this->assertNull($this->studio->upsertDish($w->otherAllyId, $edit, 'unused'));
        $this->assertTrue($this->studio->archiveDish($w->allyId, $id));
        $this->assertNull($this->studio->upsertDish($w->allyId, $edit, 'unused'));
        $this->assertSame(0, DB::table('dishes')->where('id', 'unused')->count());
    }

    public function test_archivar_un_platillo_lo_quita_de_los_tiempos_de_los_paquetes(): void
    {
        $w = $this->world;
        [$fish, $steak] = $w->mainDishIds;

        $this->assertFalse($this->studio->archiveDish($w->otherAllyId, $fish));
        $this->assertTrue($this->studio->archiveDish($w->allyId, $fish));
        $this->assertFalse($this->studio->archiveDish($w->allyId, $fish));

        $view = $this->studio->getByUserId($w->allyUserId);
        $this->assertNotNull($view);
        $this->assertNotContains($fish, array_map(static fn ($d): string => $d->id, $view->dishes));
        $this->assertSame([$steak], $view->packages[0]->courses[1]->dishIds);
        $this->assertSame(0, DB::table('course_options')->where('dish_id', $fish)->count());
        $this->assertSame(0, (int) DB::table('dishes')->where('id', $fish)->value('active'));
    }

    public function test_guarda_un_paquete_nuevo_con_tiempos_opciones_y_escalones(): void
    {
        $w = $this->world;
        $starter = $this->starterDishId();
        $draft = $this->packageDraft(null, 'Cena de mariscos', [
            $this->course('Entrada', CourseMode::AllIncluded, 3, [$starter, $starter]),
            $this->course('Fuerte', CourseMode::ChooseN, 1, $w->mainDishIds),
        ], [new StudioTier(2, 6, 180_000), new StudioTier(7, 12, 160_000)], pairing: new LocalizedText('Vino blanco', ''));

        $packageId = $this->studio->savePackage($w->allyId, $draft);

        $this->assertSame($draft->id, $packageId);
        $row = DB::table('packages')->where('id', $packageId)->first();
        $this->assertNotNull($row);
        $this->assertSame(1, (int) $row->position); // después del VIP (posición 0)
        $this->assertSame('Vino blanco', $row->pairing_es);
        $this->assertNull($row->pairing_en); // texto opcional vacío → null
        $this->assertNull($row->included_equipment_es);

        $view = $this->studio->getByUserId($w->allyUserId);
        $this->assertNotNull($view);
        $this->assertSame(['Paquete VIP', 'Cena de mariscos'], array_map(static fn ($p): string => $p->name->es, $view->packages));
        $saved = $view->packages[1];
        $this->assertFalse($saved->hasBookings);
        $this->assertEquals(new LocalizedText('Vino blanco', ''), $saved->pairing);
        $this->assertSame([1, 2], array_map(static fn ($c): int => $c->position, $saved->courses));
        $this->assertNull($saved->courses[0]->chooseCount); // "todo incluido" nunca guarda cuántos elegir
        $this->assertSame([$starter], $saved->courses[0]->dishIds); // sin repetidos
        $this->assertEqualsCanonicalizing($w->mainDishIds, $saved->courses[1]->dishIds);
        $this->assertEquals([new StudioTier(2, 6, 180_000), new StudioTier(7, 12, 160_000)], $saved->tiers);

        // El primer paquete de un aliado va en la posición 0.
        $first = $this->studio->savePackage($w->otherAllyId, $this->packageDraft(null, 'Primero', [], [new StudioTier(1, 4, 100_000)]));
        $this->assertSame(0, (int) DB::table('packages')->where('id', $first)->value('position'));
    }

    public function test_reescribe_en_su_lugar_un_paquete_sin_reservas(): void
    {
        $w = $this->world;
        $oldCourses = DB::table('package_courses')->where('package_id', $w->packageId)->pluck('id')->all();

        $draft = $this->packageDraft($w->packageId, 'Renombrado', [
            $this->course('Fuerte', CourseMode::ChooseN, 2, $w->mainDishIds),
        ], [new StudioTier(2, 10, 140_000)], durationMinutes: 240);
        $packageId = $this->studio->savePackage($w->allyId, $draft);

        $this->assertSame($w->packageId, $packageId);
        $this->assertSame(0, DB::table('package_courses')->whereIn('id', $oldCourses)->count());
        $this->assertSame(1, DB::table('packages')->where('ally_id', $w->allyId)->count());
        $view = $this->studio->getByUserId($w->allyUserId);
        $this->assertNotNull($view);
        $this->assertCount(1, $view->packages);
        $package = $view->packages[0];
        $this->assertSame([$w->packageId, 'Renombrado', 240, 0], [$package->id, $package->name->es, $package->durationMinutes, $package->position]);
        $this->assertCount(1, $package->courses);
        $this->assertSame(2, $package->courses[0]->chooseCount);
        $this->assertEquals([new StudioTier(2, 10, 140_000)], $package->tiers);
    }

    public function test_versiona_un_paquete_con_reservas_y_conserva_intacto_lo_contratado(): void
    {
        $w = $this->world;
        DB::table('packages')->where('id', $w->packageId)->update(['photo_path' => 'packages/vip.jpg']);
        $booking = $this->insertBooking($w, 'confirmed', Time::daysFromNow(10));
        DB::table('booking_selections')->insert([
            'booking_id' => $booking['id'], 'course_id' => $w->mainCourseId, 'dish_id' => $w->mainDishIds[0],
        ]);

        $draft = $this->packageDraft($w->packageId, 'Nuevo nombre', [
            $this->course('Fuerte', CourseMode::ChooseN, 1, $w->mainDishIds),
        ], [new StudioTier(2, 8, 200_000)]);
        $packageId = $this->studio->savePackage($w->allyId, $draft);

        // Se crea la versión nueva con el id de reemplazo, en la misma posición y con la misma foto.
        $this->assertSame($draft->replacementId, $packageId);
        $new = DB::table('packages')->where('id', $packageId)->first();
        $this->assertNotNull($new);
        $this->assertSame([1, 0, 'packages/vip.jpg', 'Nuevo nombre'], [(int) $new->active, (int) $new->position, $new->photo_path, $new->name_es]);

        // La anterior queda archivada e intacta: nombre, tiempos, opciones y precios contratados.
        $old = DB::table('packages')->where('id', $w->packageId)->first();
        $this->assertNotNull($old);
        $this->assertSame([0, 'Paquete VIP'], [(int) $old->active, $old->name_es]);
        $this->assertSame(
            [150_000, 130_000],
            array_map('intval', DB::table('package_price_tiers')->where('package_id', $w->packageId)->orderBy('min_guests')->pluck('price_per_person_cents')->all()),
        );
        $this->assertSame(3, DB::table('package_courses')->where('package_id', $w->packageId)->count());
        $this->assertSame(2, DB::table('course_options')->where('course_id', $w->mainCourseId)->count());
        $this->assertSame($w->packageId, DB::table('bookings')->where('id', $booking['id'])->value('package_id'));
        $this->assertSame(1, DB::table('booking_selections')->where('booking_id', $booking['id'])->count());

        // El panel solo muestra la versión vigente, que todavía no tiene reservas.
        $view = $this->studio->getByUserId($w->allyUserId);
        $this->assertNotNull($view);
        $this->assertSame([$packageId], array_map(static fn ($p): string => $p->id, $view->packages));
        $this->assertFalse($view->packages[0]->hasBookings);
        $this->assertEquals([new StudioTier(2, 8, 200_000)], $view->packages[0]->tiers);
    }

    public function test_no_guarda_ni_archiva_paquetes_de_otro_aliado(): void
    {
        $w = $this->world;
        $draft = $this->packageDraft($w->packageId, 'Robado', [], [new StudioTier(2, 4, 1_000)]);

        $this->assertNull($this->studio->savePackage($w->otherAllyId, $draft));
        $this->assertFalse($this->studio->archivePackage($w->otherAllyId, $w->packageId));
        $this->assertSame('Paquete VIP', DB::table('packages')->where('id', $w->packageId)->value('name_es'));
        $this->assertSame(2, DB::table('package_price_tiers')->where('package_id', $w->packageId)->count());

        $this->assertTrue($this->studio->archivePackage($w->allyId, $w->packageId));
        $this->assertFalse($this->studio->archivePackage($w->allyId, $w->packageId));
        $this->assertSame([], $this->studio->getByUserId($w->allyUserId)?->packages);
    }

    public function test_reemplaza_el_horario_semanal_y_las_fechas_bloqueadas(): void
    {
        $w = $this->world;
        $this->studio->setAvailability($w->allyId, [
            new WeeklyWindow(6, 600, 840),
            new WeeklyWindow(1, 960, 1440),
            new WeeklyWindow(1, 540, 780),
        ], ['2027-03-01', '2027-02-14']);

        $view = $this->studio->getByUserId($w->allyUserId);
        $this->assertNotNull($view);
        $this->assertEquals([
            new WeeklyWindow(1, 540, 780),
            new WeeklyWindow(1, 960, 1440), // "24:00" ida y vuelta
            new WeeklyWindow(6, 600, 840),
        ], $view->windows);
        $this->assertSame(['2027-02-14', '2027-03-01'], $view->blockedDates);
        $this->assertSame(7, DB::table('availability_windows')->where('ally_id', $w->otherAllyId)->count());

        $this->studio->setAvailability($w->allyId, [], []);
        $view = $this->studio->getByUserId($w->allyUserId);
        $this->assertNotNull($view);
        $this->assertSame([], $view->windows);
        $this->assertSame([], $view->blockedDates);
    }

    public function test_guarda_las_fotos_y_null_significa_no_cambiar(): void
    {
        $w = $this->world;

        $this->studio->setMedia($w->allyId, avatarPath: 'avatars/mariana.jpg');
        $this->studio->setMedia($w->allyId, galleryPaths: ['gallery/1.jpg', 'gallery/2.jpg']);
        $this->studio->setMedia($w->allyId);

        $view = $this->studio->getByUserId($w->allyUserId);
        $this->assertNotNull($view);
        $this->assertSame('avatars/mariana.jpg', $view->avatarPath);
        $this->assertSame(['gallery/1.jpg', 'gallery/2.jpg'], $view->galleryPaths);

        $this->studio->setMedia($w->allyId, galleryPaths: []);
        $view = $this->studio->getByUserId($w->allyUserId);
        $this->assertNotNull($view);
        $this->assertSame('avatars/mariana.jpg', $view->avatarPath);
        $this->assertSame([], $view->galleryPaths);
    }

    private function starterDishId(): string
    {
        return (string) DB::table('dishes')
            ->where('ally_id', $this->world->allyId)
            ->where('category', 'starter')
            ->value('id');
    }

    /** @param  list<string>  $dishIds */
    private function course(string $name, CourseMode $mode, ?int $chooseCount, array $dishIds): PackageDraftCourse
    {
        return new PackageDraftCourse($this->ids->uuid(), new LocalizedText($name, $name), $mode, $chooseCount, $dishIds);
    }

    /**
     * @param  list<PackageDraftCourse>  $courses
     * @param  list<StudioTier>  $tiers
     */
    private function packageDraft(
        ?string $existingId,
        string $name,
        array $courses,
        array $tiers,
        int $durationMinutes = 180,
        ?LocalizedText $pairing = null,
    ): PackageDraft {
        return new PackageDraft(
            existingId: $existingId,
            id: $existingId ?? $this->ids->uuid(),
            replacementId: $this->ids->uuid(),
            name: new LocalizedText($name, $name),
            description: new LocalizedText('Descripción', 'Description'),
            pairing: $pairing ?? new LocalizedText('', ''),
            includedEquipment: new LocalizedText('', ''),
            durationMinutes: $durationMinutes,
            minGuests: 2,
            maxGuests: 12,
            courses: $courses,
            tiers: $tiers,
        );
    }
}
