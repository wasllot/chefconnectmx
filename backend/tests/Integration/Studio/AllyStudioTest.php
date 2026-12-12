<?php

declare(strict_types=1);

namespace Tests\Integration\Studio;

use App\Application\Actor;
use App\Application\Ports\AllyManagementRepository;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StudioPackage;
use App\Application\Ports\StudioTier;
use App\Application\ReadModels\CatalogFilters;
use App\Application\ReadModels\CatalogReader;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Studio\AddGalleryPhoto;
use App\Application\UseCases\Studio\AddGalleryPhotoInput;
use App\Application\UseCases\Studio\ArchiveDish;
use App\Application\UseCases\Studio\ArchiveDishInput;
use App\Application\UseCases\Studio\ArchivePackage;
use App\Application\UseCases\Studio\ArchivePackageInput;
use App\Application\UseCases\Studio\PackageCourseInput;
use App\Application\UseCases\Studio\PublishAllyProfile;
use App\Application\UseCases\Studio\PublishAllyProfileInput;
use App\Application\UseCases\Studio\RemoveGalleryPhoto;
use App\Application\UseCases\Studio\RemoveGalleryPhotoInput;
use App\Application\UseCases\Studio\SaveAvailability;
use App\Application\UseCases\Studio\SaveAvailabilityInput;
use App\Application\UseCases\Studio\SaveDish;
use App\Application\UseCases\Studio\SaveDishInput;
use App\Application\UseCases\Studio\SavePackage;
use App\Application\UseCases\Studio\SetAvatar;
use App\Application\UseCases\Studio\SetAvatarInput;
use App\Application\UseCases\Studio\SetPayoutAccount;
use App\Application\UseCases\Studio\SetPayoutAccountInput;
use App\Application\UseCases\Studio\StudioChange;
use App\Application\UseCases\Studio\StudioReadinessEvaluator;
use App\Application\UseCases\Studio\UnpublishAllyProfile;
use App\Application\UseCases\Studio\UnpublishAllyProfileInput;
use App\Application\UseCases\Studio\UpdateAllyProfile;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Ally\DishCategory;
use App\Domain\Booking\BookingSelection;
use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\MenuPackageValidator;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Pricing\PriceTiers;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\Support\Time;

/**
 * Casos de uso del panel del aliado contra MySQL real (`tests/integration/ally-studio.test.ts`, mismos escenarios). Solo se
 * simula lo externo: el almacenamiento de archivos y el traductor.
 */
final class AllyStudioTest extends StudioTestCase
{
    // ---- perfil del aliado ---------------------------------------------------------------------

    #[TestDox('traduce al otro idioma lo que el aliado dejó vacío y respeta lo que ya escribió en ambos')]
    public function test_traduce_al_otro_idioma_lo_que_el_aliado_dejo_vacio_y_respeta_lo_que_ya_escribio_en_ambos(): void
    {
        $result = $this->updateProfile([
            'headline' => new LocalizedText('Coctelería de autor', 'My own English tagline'),
            'bio' => self::es('Hola, soy Diego'),
        ]);
        $this->assertTrue($result->isOk());

        $view = $this->studio();
        $this->assertEquals(new LocalizedText('Coctelería de autor', 'My own English tagline'), $view->headline);
        $this->assertEquals(new LocalizedText('Hola, soy Diego', '[en] Hola, soy Diego'), $view->bio);
        $this->assertSame(Locale::Es, $view->sourceLocale);
        $this->assertCount(1, $this->fakes->translator->calls);
        $this->assertSame(['bio'], array_keys($this->fakes->translator->calls[0]['fields']));
    }

    #[TestDox('si la traducción falla guarda igual lo que escribió')]
    public function test_si_la_traduccion_falla_guarda_igual_lo_que_escribio(): void
    {
        $this->fakes->translator->fail = true;

        $this->assertSame('ok', self::code($this->updateProfile(['bio' => self::es('Hola')])));
        $this->assertEquals(new LocalizedText('Hola', ''), $this->studio()->bio);
        $this->assertTrue($this->logger->has('warning', 'No se pudo traducir'));
    }

    #[TestDox('valida el máximo semanal, las zonas y quién edita')]
    public function test_valida_el_maximo_semanal_las_zonas_y_quien_edita(): void
    {
        $this->assertSame('validation_failed', self::code($this->updateProfile(['maxEventsPerWeek' => 0])));
        $this->assertSame('validation_failed', self::code($this->updateProfile(['maxEventsPerWeek' => 15])));
        $this->assertSame('validation_failed', self::code($this->updateProfile(['zoneIds' => ['00000000-0000-4000-8000-0000000000ff']])));
        $this->assertSame('validation_failed', self::code($this->updateProfile(['cuisineIds' => ['00000000-0000-4000-8000-0000000000ff']])));
        $this->assertSame('forbidden', self::code($this->updateProfile(['actor' => $this->world->actors['diner']])));
    }

    #[TestDox('un aliado que aún no está aprobado no puede editar su panel')]
    public function test_un_aliado_que_aun_no_esta_aprobado_no_puede_editar_su_panel(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->update(['status' => 'pending']);

        $this->assertSame('forbidden', self::code($this->updateProfile()));
    }

    #[TestDox('guarda la CLABE solo si el dígito verificador es correcto')]
    public function test_guarda_la_clabe_solo_si_el_digito_verificador_es_correcto(): void
    {
        $setPayoutAccount = $this->app->make(SetPayoutAccount::class);

        $this->assertSame('invalid_clabe', self::code($setPayoutAccount->execute(new SetPayoutAccountInput($this->actor(), '002010077777777772'))));
        $this->assertSame('ok', self::code($setPayoutAccount->execute(new SetPayoutAccountInput($this->actor(), '0020 1007 7777 7777 71'))));
        $this->assertSame(self::CLABE, $this->studio()->clabe);
        $this->assertSame(1, DB::table('audit_log')->where('action', 'ally.payout_account')->count());
    }

    // ---- platillos y paquetes ------------------------------------------------------------------

    #[TestDox('crea, edita y archiva platillos; al archivar se quita de los paquetes')]
    public function test_crea_edita_y_archiva_platillos_al_archivar_se_quita_de_los_paquetes(): void
    {
        [$a, $b, $c] = $this->threeDishes();
        $this->assertSame(['Entrada', 'Fuerte A', 'Fuerte B'], array_map(static fn ($d): string => $d->name->es, $this->studio()->dishes));
        $this->assertSame('[en] Fuerte A', $this->studio()->dishes[1]->name->en);

        $edited = $this->app->make(SaveDish::class)->execute($this->dishInput(['dishId' => $b, 'name' => self::es('Fuerte A mejorado')]));
        $this->assertSame($b, $edited->unwrap()->dishId);

        $packageId = $this->savePackage([$a, $b, $c]);
        $this->assertSame('ok', self::code($this->archiveDish($c)));
        $package = $this->packageOf($packageId);
        $this->assertSame([$b], $package->courses[1]->dishIds);
        $this->assertSame('not_found', self::code($this->archiveDish($c)));
        $this->assertSame('validation_failed', self::code($this->app->make(SaveDish::class)->execute($this->dishInput(['name' => self::es('  ')]))));
    }

    #[TestDox('un aliado no puede tocar los platillos de otro')]
    public function test_un_aliado_no_puede_tocar_los_platillos_de_otro(): void
    {
        $dishOfMariana = (string) DB::table('dishes')->where('ally_id', $this->world->allyId)->value('id');

        $result = $this->app->make(SaveDish::class)->execute($this->dishInput(['dishId' => $dishOfMariana, 'name' => self::es('Robado')]));
        $this->assertSame('not_found', self::code($result));
        $this->assertSame('not_found', self::code($this->archiveDish($dishOfMariana)));
        $this->assertSame('Ceviche de la bahía', DB::table('dishes')->where('id', $dishOfMariana)->value('name_es'));
    }

    #[TestDox('crea un paquete con tiempos, escalones de precio y traduce nombres')]
    public function test_crea_un_paquete_con_tiempos_escalones_de_precio_y_traduce_nombres(): void
    {
        $packageId = $this->savePackage($this->threeDishes());

        $package = $this->packageOf($packageId);
        $this->assertEquals(new LocalizedText('Paquete clásico', '[en] Paquete clásico'), $package->name);
        $this->assertSame([
            ['Entrada', '[en] Entrada', 'all_included', null, 1],
            ['Plato fuerte', '[en] Plato fuerte', 'choose_n', 1, 2],
        ], array_map(static fn ($c): array => [$c->name->es, $c->name->en, $c->mode->value, $c->chooseCount, count($c->dishIds)], $package->courses));
        $this->assertSame(
            [[2, 4, 150_000], [5, 8, 130_000]],
            array_map(static fn (StudioTier $t): array => [$t->minGuests, $t->maxGuests, $t->priceCents], $package->tiers),
        );
    }

    #[TestDox('rechaza paquetes mal armados con las reglas del dominio')]
    public function test_rechaza_paquetes_mal_armados_con_las_reglas_del_dominio(): void
    {
        $dishIds = $this->threeDishes();
        $save = fn (array $overrides): Result => $this->app->make(SavePackage::class)->execute($this->packageInput($dishIds, $overrides));

        // hueco
        $this->assertSame('price_tiers_invalid', self::code($save(['tiers' => [new StudioTier(2, 3, 1000), new StudioTier(5, 8, 900)]])));
        // traslape
        $this->assertSame('price_tiers_invalid', self::code($save(['tiers' => [new StudioTier(2, 5, 1000), new StudioTier(5, 8, 900)]])));
        // no cubre el rango
        $this->assertSame('price_tiers_invalid', self::code($save(['tiers' => [new StudioTier(2, 6, 1000)]])));
        // elige 3 de 1
        $this->assertSame('package_invalid', self::code($save(['courses' => [
            new PackageCourseInput(self::es('Entrada'), CourseMode::ChooseN, 3, [$dishIds[0]]),
        ]])));
        $this->assertSame('package_invalid', self::code($save(['courses' => []])));
        // platillo ajeno
        $this->assertSame('package_invalid', self::code($save(['courses' => [
            new PackageCourseInput(self::es('X'), CourseMode::AllIncluded, null, ['00000000-0000-4000-8000-0000000000ee']),
        ]])));
        $this->assertSame('validation_failed', self::code($save(['name' => self::es('  ')])));
        $this->assertSame([], $this->studio()->packages);
    }

    #[TestDox('un perfil admite como máximo 4 paquetes activos')]
    public function test_un_perfil_admite_como_maximo_4_paquetes_activos(): void
    {
        $dishIds = $this->threeDishes();
        for ($i = 0; $i < 4; $i++) {
            $this->savePackage($dishIds, ['name' => self::es("Paquete {$i}")]);
        }

        $this->assertSame('package_count_out_of_range', self::code($this->app->make(SavePackage::class)->execute($this->packageInput($dishIds))));
    }

    #[TestDox('editar un paquete sin reservas lo actualiza en su lugar')]
    public function test_editar_un_paquete_sin_reservas_lo_actualiza_en_su_lugar(): void
    {
        $dishIds = $this->threeDishes();
        $packageId = $this->savePackage($dishIds);

        $again = $this->savePackage($dishIds, ['packageId' => $packageId, 'name' => self::es('Renombrado'), 'durationMinutes' => 240]);

        $this->assertSame($packageId, $again);
        $packages = $this->studio()->packages;
        $this->assertCount(1, $packages);
        $this->assertSame($packageId, $packages[0]->id);
        $this->assertSame(240, $packages[0]->durationMinutes);
        $this->assertSame('Renombrado', $packages[0]->name->es);
    }

    #[TestDox('lo ya contratado no cambia: editar un paquete con reservas crea uno nuevo y archiva el anterior')]
    public function test_lo_ya_contratado_no_cambia_editar_un_paquete_con_reservas_crea_uno_nuevo_y_archiva_el_anterior(): void
    {
        // Una reserva pagada del paquete VIP de Mariana (aquí se inserta directo: el flujo de reserva tiene sus propias pruebas).
        $bookingId = $this->insertPaidBooking();
        $oldPackageId = $this->world->packageId;

        // Mariana (dueña del paquete reservado) lo edita.
        $dishes = array_map(static fn ($d): string => $d->id, $this->studio($this->world->allyUserId)->dishes);
        $result = $this->app->make(SavePackage::class)->execute($this->packageInput([$dishes[0], $dishes[1], $dishes[2]], [
            'actor' => $this->world->actors['ally'],
            'packageId' => $oldPackageId,
            'name' => self::es('Nuevo nombre'),
            'tiers' => [new StudioTier(2, 8, 200_000)],
        ]));
        $this->assertTrue($result->isOk());
        $newId = $result->unwrap()->packageId;
        $this->assertNotSame($oldPackageId, $newId);

        $old = DB::table('packages')->where('id', $oldPackageId)->first(['active', 'name_es']);
        $this->assertNotNull($old);
        $this->assertSame([false, 'Paquete VIP'], [(bool) $old->active, $old->name_es]); // intacto
        $this->assertSame(
            [150_000, 130_000], // precios contratados intactos
            DB::table('package_price_tiers')->where('package_id', $oldPackageId)->orderBy('min_guests')->pluck('price_per_person_cents')->map(static fn ($c): int => (int) $c)->all(),
        );
        $this->assertSame($oldPackageId, DB::table('bookings')->where('id', $bookingId)->value('package_id'));
        // Solo el paquete nuevo queda vigente (y, como el perfil ya no cumple los requisitos, se despublicó).
        $view = $this->studio($this->world->allyUserId);
        $this->assertSame(['Nuevo nombre'], array_map(static fn ($p): string => $p->name->es, $view->packages));
        $this->assertNull($view->publishedAt);
    }

    #[TestDox('archiva paquetes (y solo los propios)')]
    public function test_archiva_paquetes_y_solo_los_propios(): void
    {
        $packageId = $this->savePackage($this->threeDishes());

        $this->assertSame('not_found', self::code($this->archivePackage($packageId, $this->world->actors['ally']))); // es de Diego
        $this->assertSame('ok', self::code($this->archivePackage($packageId)));
        $this->assertSame([], $this->studio()->packages);
    }

    #[TestDox('un paquete archivado no se puede editar: no revive ni permite pasar del máximo de 4 activos')]
    public function test_un_paquete_archivado_no_se_puede_editar_no_revive_ni_permite_pasar_del_maximo(): void
    {
        $dishIds = $this->threeDishes();
        $packages = [];
        for ($i = 0; $i < 4; $i++) {
            $packages[] = $this->savePackage($dishIds, ['name' => self::es("Paquete {$i}")]);
        }
        $this->assertSame('ok', self::code($this->archivePackage($packages[0])));
        $fourth = $this->savePackage($dishIds, ['name' => self::es('Paquete nuevo')]);

        // Con el id del archivado (y ya con 4 activos) no se edita, no se reactiva ni se crea una versión nueva.
        $result = $this->app->make(SavePackage::class)->execute($this->packageInput($dishIds, [
            'packageId' => $packages[0],
            'name' => self::es('Revivido'),
        ]));
        $this->assertSame('not_found', self::code($result));
        $this->assertSame('El paquete no existe', $result->error()->getMessage());
        $this->assertFalse((bool) DB::table('packages')->where('id', $packages[0])->value('active'));
        $this->assertSame('Paquete 0', DB::table('packages')->where('id', $packages[0])->value('name_es'));
        $this->assertSame(
            [$packages[1], $packages[2], $packages[3], $fourth],
            array_map(static fn ($p): string => $p->id, $this->studio()->packages),
        );
        $this->assertSame(5, DB::table('packages')->where('ally_id', $this->world->otherAllyId)->count());

        // Tampoco con un paquete activo de otro aliado.
        $this->assertSame('not_found', self::code($this->app->make(SavePackage::class)->execute(
            $this->packageInput($dishIds, ['packageId' => $this->world->packageId]),
        )));
        $this->assertSame('Paquete VIP', DB::table('packages')->where('id', $this->world->packageId)->value('name_es'));
    }

    #[TestDox('un paquete archivado con reservas no se versiona de nuevo: no aparece un paquete activo nuevo')]
    public function test_un_paquete_archivado_con_reservas_no_se_versiona_de_nuevo(): void
    {
        $mariana = $this->world->actors['ally'];
        $this->insertPaidBooking();
        $this->assertSame('ok', self::code($this->archivePackage($this->world->packageId, $mariana)));

        $dishes = array_map(static fn ($d): string => $d->id, $this->studio($this->world->allyUserId)->dishes);
        $result = $this->app->make(SavePackage::class)->execute($this->packageInput([$dishes[0], $dishes[1], $dishes[2]], [
            'actor' => $mariana,
            'packageId' => $this->world->packageId,
            'name' => self::es('Revivido'),
        ]));

        $this->assertSame('not_found', self::code($result));
        $this->assertSame([], $this->studio($this->world->allyUserId)->packages);
        $this->assertSame(1, DB::table('packages')->where('ally_id', $this->world->allyId)->count());
    }

    // ---- disponibilidad y fotos ----------------------------------------------------------------

    #[TestDox('guarda el horario semanal y las fechas bloqueadas, y rechaza horarios inválidos')]
    public function test_guarda_el_horario_semanal_y_las_fechas_bloqueadas_y_rechaza_horarios_invalidos(): void
    {
        $saveAvailability = $this->app->make(SaveAvailability::class);

        $result = $saveAvailability->execute(new SaveAvailabilityInput(
            $this->actor(),
            [new WeeklyWindow(5, 1020, 1380), new WeeklyWindow(6, 720, 1440)],
            ['2027-12-25', '2027-01-01'],
        ));
        $this->assertTrue($result->isOk());
        $view = $this->studio();
        $this->assertEquals([new WeeklyWindow(5, 1020, 1380), new WeeklyWindow(6, 720, 1440)], $view->windows);
        $this->assertSame(['2027-01-01', '2027-12-25'], $view->blockedDates);

        $overlapping = $saveAvailability->execute(new SaveAvailabilityInput(
            $this->actor(),
            [new WeeklyWindow(1, 600, 800), new WeeklyWindow(1, 700, 900)],
            [],
        ));
        $this->assertSame('availability_invalid', self::code($overlapping));
        $this->assertCount(2, $this->studio()->windows); // no se perdió lo anterior
    }

    #[TestDox('sube fotos verificadas por su contenido, con un máximo de 12, y las borra')]
    public function test_sube_fotos_verificadas_por_su_contenido_con_un_maximo_de_12_y_las_borra(): void
    {
        $addPhoto = $this->app->make(AddGalleryPhoto::class);
        $removePhoto = $this->app->make(RemoveGalleryPhoto::class);

        $path = $addPhoto->execute(new AddGalleryPhotoInput($this->actor(), self::photo()))->unwrap()->path;
        $this->assertStringStartsWith("{$this->world->otherAllyUserId}/gallery-", $path);
        $this->assertStringEndsWith('.png', $path);
        $this->assertTrue($this->fakes->storage->has(StorageBucket::AllyMedia, $path));

        $this->assertSame('upload_invalid', self::code($addPhoto->execute(new AddGalleryPhotoInput(
            $this->actor(),
            new UploadedFile('doc.pdf', 'image/png', self::PDF),
        ))));
        for ($i = 0; $i < 11; $i++) {
            $addPhoto->execute(new AddGalleryPhotoInput($this->actor(), self::photo()));
        }
        $this->assertSame('validation_failed', self::code($addPhoto->execute(new AddGalleryPhotoInput($this->actor(), self::photo()))));
        $this->assertCount(12, $this->studio()->galleryPaths);

        $this->assertSame('ok', self::code($removePhoto->execute(new RemoveGalleryPhotoInput($this->actor(), $path))));
        $this->assertFalse($this->fakes->storage->has(StorageBucket::AllyMedia, $path));
        $this->assertNotContains($path, $this->studio()->galleryPaths);
        $this->assertSame('not_found', self::code($removePhoto->execute(new RemoveGalleryPhotoInput($this->actor(), 'otra/ruta.png'))));
    }

    #[TestDox('si el almacenamiento falla al subir la foto no se guarda la ruta')]
    public function test_si_el_almacenamiento_falla_al_subir_la_foto_no_se_guarda_la_ruta(): void
    {
        $this->fakes->storage->failUploads = true;

        $this->assertSame('upload_failed', self::code($this->app->make(AddGalleryPhoto::class)->execute(new AddGalleryPhotoInput($this->actor(), self::photo()))));
        $this->assertSame('upload_failed', self::code($this->app->make(SetAvatar::class)->execute(new SetAvatarInput($this->actor(), self::photo()))));
        $this->assertSame([], $this->studio()->galleryPaths);
        $this->assertNull($this->studio()->avatarPath);
        $this->assertTrue($this->logger->has('error', 'No se pudo subir'));
    }

    #[TestDox('la foto de perfil reemplaza a la anterior y borra el archivo viejo')]
    public function test_la_foto_de_perfil_reemplaza_a_la_anterior_y_borra_el_archivo_viejo(): void
    {
        $setAvatar = $this->app->make(SetAvatar::class);

        $first = $setAvatar->execute(new SetAvatarInput($this->actor(), self::photo()))->unwrap()->path;
        $second = $setAvatar->execute(new SetAvatarInput($this->actor(), self::photo()))->unwrap()->path;

        $this->assertStringStartsWith("{$this->world->otherAllyUserId}/avatar-", $second);
        $this->assertSame($second, $this->studio()->avatarPath);
        $this->assertFalse($this->fakes->storage->has(StorageBucket::AllyMedia, $first));
        $this->assertTrue($this->fakes->storage->has(StorageBucket::AllyMedia, $second));
    }

    // ---- publicación del perfil ----------------------------------------------------------------

    #[TestDox('no se publica hasta cumplir toda la lista y dice exactamente qué falta')]
    public function test_no_se_publica_hasta_cumplir_toda_la_lista_y_dice_exactamente_que_falta(): void
    {
        $blocked = $this->publish();

        $this->assertSame('publish_blocked', self::code($blocked));
        $this->assertSame([
            'bio_too_short',
            'missing_gallery_photos',
            'package_count_out_of_range',
            'no_payout_account',
        ], $blocked->error()->details['issues']);
        $this->assertSame([], $blocked->error()->details['invalidPackages']);
        $this->assertFalse(StudioReadinessEvaluator::evaluate($this->studio(), BusinessRules::defaults())->ready);
        $this->assertNotContains('diego-salazar', $this->catalogSlugs(new CatalogFilters(type: AllyType::Chef)));
    }

    #[TestDox('con todo completo se publica, aparece en el catálogo y es reservable')]
    public function test_con_todo_completo_se_publica_aparece_en_el_catalogo_y_es_reservable(): void
    {
        $this->completeProfile();
        $readiness = StudioReadinessEvaluator::evaluate($this->studio(), BusinessRules::defaults());
        $this->assertTrue($readiness->ready);
        $this->assertSame([], $readiness->issues);
        $this->assertSame([], $readiness->invalidPackages);

        $this->assertSame('ok', self::code($this->publish()));
        $this->assertContains('diego-salazar', $this->catalogSlugs(new CatalogFilters));

        // Reservable: el contexto de reserva tiene al aliado publicado y su paquete cotiza, admite la selección y cabe en la agenda.
        // (Las mismas comprobaciones que hace `SubmitBookingRequest`, que es del área de reservas.)
        $package = $this->studio()->packages[0];
        $context = $this->app->make(CatalogReader::class)->getBookingContext($this->world->otherAllyId, $package->id);
        $this->assertNotNull($context);
        $this->assertTrue($context->ally->published);
        $this->assertSame(AllyStatus::Approved, $context->ally->status);
        $this->assertTrue(MenuPackageValidator::validate($context->package)->isOk());
        $this->assertTrue(MenuPackageValidator::validateGuestCount($context->package, 3)->isOk());
        $this->assertTrue(MenuPackageValidator::validateSelections($context->package, [
            new BookingSelection($context->package->courses[1]->id, $context->package->courses[1]->options[0]),
        ])->isOk());
        $this->assertSame(150_000 * 3, PriceTiers::quote($context->package->tiers, 3, BusinessRules::defaults())->unwrap()->total->cents);
        $startsAt = self::localAt(30);
        $this->assertTrue(AvailabilityPolicy::canHostEvent(
            $context->ally->availability,
            $startsAt,
            MexicoTime::addMinutes($startsAt, $context->package->durationMinutes),
            [],
        )->isOk());

        $this->assertSame(1, DB::table('audit_log')->where('action', 'ally.publish')->count());
    }

    #[TestDox('un perfil publicado se despublica solo si un cambio lo deja incompleto')]
    public function test_un_perfil_publicado_se_despublica_solo_si_un_cambio_lo_deja_incompleto(): void
    {
        ['packages' => $packages] = $this->completeProfile();
        $this->publish();

        // Un cambio que lo deja completo no lo despublica.
        $this->assertEquals(Result::ok(new StudioChange(false)), $this->updateProfile(['headline' => self::es('Nueva frase')]));
        $this->assertNotNull($this->studio()->publishedAt);

        $result = $this->archivePackage($packages[0]);
        $this->assertEquals(Result::ok(new StudioChange(true)), $result);
        $this->assertNull($this->studio()->publishedAt);
        $this->assertNotContains('diego-salazar', $this->catalogSlugs(new CatalogFilters));
        $this->assertSame('publish_blocked', self::code($this->publish()));
        $this->assertSame(1, DB::table('audit_log')->where('action', 'ally.auto_unpublish')->count());
    }

    #[TestDox('el aliado puede despublicar y volver a publicar; un perfil oculto por el equipo no')]
    public function test_el_aliado_puede_despublicar_y_volver_a_publicar_un_perfil_oculto_por_el_equipo_no(): void
    {
        $this->completeProfile();
        $this->publish();
        $this->assertSame('ok', self::code($this->unpublish()));
        $this->assertNotContains('diego-salazar', $this->catalogSlugs(new CatalogFilters));
        $this->assertSame('ok', self::code($this->publish()));

        // El equipo lo oculta (lo que hace `SetAllyVisibility` con `visible: false`).
        $this->app->make(AllyManagementRepository::class)->setStatus($this->world->otherAllyId, AllyStatus::Hidden, null, Time::now());
        $this->assertSame('ok', self::code($this->unpublish())); // oculto, todavía puede editar y despublicar
        $forbidden = $this->publish();
        $this->assertSame('forbidden', self::code($forbidden));
        $this->assertSame('Tu perfil está oculto por el equipo', $forbidden->error()->getMessage());
    }

    // ---- ayudas --------------------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $overrides
     * @return Result<StudioChange>
     */
    private function updateProfile(array $overrides = []): Result
    {
        return $this->app->make(UpdateAllyProfile::class)->execute($this->profileInput($overrides));
    }

    /** @param  array<string, mixed>  $overrides  Nombres de propiedad de `SaveDishInput`. */
    private function dishInput(array $overrides = []): SaveDishInput
    {
        return new SaveDishInput(...[
            'actor' => $this->actor(),
            'sourceLocale' => Locale::Es,
            'dishId' => null,
            'category' => DishCategory::Main,
            'name' => self::es('Platillo'),
            'description' => self::es(''),
            ...$overrides,
        ]);
    }

    /** @return Result<StudioChange> */
    private function archiveDish(string $dishId): Result
    {
        return $this->app->make(ArchiveDish::class)->execute(new ArchiveDishInput($this->actor(), $dishId));
    }

    /** @return Result<StudioChange> */
    private function archivePackage(string $packageId, ?Actor $actor = null): Result
    {
        return $this->app->make(ArchivePackage::class)->execute(new ArchivePackageInput($actor ?? $this->actor(), $packageId));
    }

    /** @return Result<null> */
    private function publish(): Result
    {
        return $this->app->make(PublishAllyProfile::class)->execute(new PublishAllyProfileInput($this->actor()));
    }

    /** @return Result<null> */
    private function unpublish(): Result
    {
        return $this->app->make(UnpublishAllyProfile::class)->execute(new UnpublishAllyProfileInput($this->actor()));
    }

    private function packageOf(string $packageId): StudioPackage
    {
        foreach ($this->studio()->packages as $package) {
            if ($package->id === $packageId) {
                return $package;
            }
        }
        $this->fail("No está el paquete {$packageId}");
    }

    /** @return list<string> */
    private function catalogSlugs(CatalogFilters $filters): array
    {
        return array_map(static fn ($ally): string => $ally->slug, $this->app->make(CatalogReader::class)->search($filters));
    }

    /** Dentro de `$days` días a las 19:00 hora de México (`localAt` del arnés TS). */
    private static function localAt(int $days): DateTimeImmutable
    {
        $date = MexicoTime::toLocalDateTime(Time::daysFromNow($days))->date;
        $instant = MexicoTime::fromLocalDateTime($date, '19:00');
        self::assertNotNull($instant);

        return $instant;
    }

    /** Reserva confirmada (pagada) de 4 personas del paquete VIP de Mariana. Devuelve su id. */
    private function insertPaidBooking(): string
    {
        $id = '00000000-0000-4000-b000-000000000001';
        $now = Sql::dateTime(Time::now());
        $startsAt = self::localAt(30);
        DB::table('bookings')->insert([
            'id' => $id,
            'folio' => 'CCMX-STUDIO1',
            'diner_id' => $this->world->dinerId,
            'ally_id' => $this->world->allyId,
            'package_id' => $this->world->packageId,
            'zone_id' => $this->world->zoneId,
            'starts_at' => Sql::dateTime($startsAt),
            'ends_at' => Sql::dateTime(MexicoTime::addHours($startsAt, 3)),
            'address' => 'Calle del Mar 12, Sayulita',
            'guests' => 4,
            'has_health_restrictions' => false,
            'terms_version' => 'terms-test',
            'terms_accepted_at' => $now,
            'price_per_person_cents' => 150_000,
            'total_cents' => 600_000,
            'commission_cents' => 108_000,
            'ally_payout_cents' => 492_000,
            'status' => 'confirmed',
            'acceptance_deadline' => $now,
            'non_refundable' => false,
            'paid_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
            'version' => 2,
        ]);

        return $id;
    }
}
