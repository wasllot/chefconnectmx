<?php

declare(strict_types=1);

namespace Tests\Feature\Studio;

use App\Application\Ports\StorageBucket;
use App\Application\ReadModels\CatalogFilters;
use App\Application\ReadModels\CatalogReader;
use App\Domain\Catalog\PackageInclusion;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Cada endpoint del panel del aliado (tabla «Panel del aliado» de docs/API.md y sus «Acuerdos con el cliente»): la respuesta de
 * éxito con su forma exacta y su error de negocio con el código y el estado HTTP que espera el front.
 */
final class StudioEndpointsTest extends StudioApiTestCase
{
    // ---- GET /ally/studio ----------------------------------------------------------------------

    public function test_el_estudio_trae_el_panel_y_la_lista_de_verificacion_con_las_claves_del_ts(): void
    {
        $this->asMariana();
        $this->putJson(self::API.'/payout-account', ['clabe' => self::CLABE])->assertOk();
        DB::table('availability_blocks')->insert(['ally_id' => $this->world->allyId, 'blocked_on' => '2027-02-14', 'reason' => null]);

        $response = $this->getJson(self::API.'/studio')->assertOk();

        $this->assertSame(['studio', 'readiness'], array_keys($response->json('data')));
        $this->assertSame([
            'allyId', 'userId', 'type', 'slug', 'displayName', 'status', 'publishedAt', 'reviewNote', 'sourceLocale', 'headline',
            'bio', 'experienceYears', 'languages', 'transport', 'certifications', 'specialConditions', 'maxEventsPerWeek',
            'avatarPath', 'galleryPaths', 'clabe', 'zoneIds', 'cuisineIds', 'dishes', 'packages', 'windows', 'blockedDates',
            'guidelines',
        ], array_keys($response->json('data.studio')));
        $response
            ->assertJsonPath('data.studio.allyId', $this->world->allyId)
            ->assertJsonPath('data.studio.userId', $this->world->allyUserId)
            ->assertJsonPath('data.studio.type', 'chef')
            ->assertJsonPath('data.studio.status', 'approved')
            ->assertJsonPath('data.studio.publishedAt', '2027-01-10T18:00:00.000Z')
            ->assertJsonPath('data.studio.reviewNote', null)
            ->assertJsonPath('data.studio.sourceLocale', 'es')
            ->assertJsonPath('data.studio.headline', ['es' => 'Cocina de autor', 'en' => 'Signature cuisine'])
            ->assertJsonPath('data.studio.languages', [])
            ->assertJsonPath('data.studio.avatarPath', null)
            ->assertJsonPath('data.studio.galleryPaths', [])
            // La CLABE va completa: el front solo muestra los últimos dígitos.
            ->assertJsonPath('data.studio.clabe', self::CLABE)
            ->assertJsonPath('data.studio.zoneIds', [$this->world->zoneId])
            ->assertJsonPath('data.studio.cuisineIds', [])
            ->assertJsonPath('data.studio.blockedDates', ['2027-02-14'])
            ->assertJsonPath('data.studio.guidelines', []);
        $starterDishId = (string) DB::table('course_options')->where('course_id', $this->world->starterCourseId)->value('dish_id');
        $this->assertCount(7, $response->json('data.studio.windows'));
        $this->assertSame(['isoWeekday' => 1, 'startMinute' => 600, 'endMinute' => 1440], $response->json('data.studio.windows.0'));
        $this->assertSame([
            'id' => $this->world->mainDishIds[0],
            'category' => 'main',
            'name' => ['es' => 'Pescado zarandeado', 'en' => 'Pescado zarandeado'],
            'description' => ['es' => '', 'en' => ''],
            'photoPath' => null,
        ], $response->json('data.studio.dishes.1'));
        $this->assertSame([
            'id' => $this->world->packageId,
            'position' => 0,
            'name' => ['es' => 'Paquete VIP', 'en' => 'VIP Package'],
            'description' => ['es' => 'Entrada, plato fuerte y postre', 'en' => 'Starter, main and dessert'],
            'pairing' => ['es' => '', 'en' => ''],
            'includedEquipment' => ['es' => '', 'en' => ''],
            'durationMinutes' => 180,
            'minGuests' => 2,
            'maxGuests' => 10,
            'photoPath' => null,
            'hasBookings' => false,
            'courses' => [
                ['position' => 1, 'name' => ['es' => 'Entrada', 'en' => 'Starter'], 'mode' => 'all_included', 'chooseCount' => null, 'dishIds' => [$starterDishId]],
                ['position' => 2, 'name' => ['es' => 'Plato fuerte', 'en' => 'Main'], 'mode' => 'choose_n', 'chooseCount' => 1, 'dishIds' => $this->world->mainDishIds],
                ['position' => 3, 'name' => ['es' => 'Postre', 'en' => 'Dessert'], 'mode' => 'choose_n', 'chooseCount' => 1, 'dishIds' => $this->world->dessertDishIds],
            ],
            'tiers' => [
                ['minGuests' => 2, 'maxGuests' => 4, 'priceCents' => 150000],
                ['minGuests' => 5, 'maxGuests' => 10, 'priceCents' => 130000],
            ],
            // El paquete del escenario no declaró inclusiones: se lee con el reparto estándar del chef (P-01).
            'inclusions' => [
                ['item' => 'groceries', 'included' => true],
                ['item' => 'onsite_service', 'included' => true],
                ['item' => 'kitchen_cleanup', 'included' => true],
                ['item' => 'cooking_equipment', 'included' => true],
                ['item' => 'tableware', 'included' => false],
                ['item' => 'beverages', 'included' => false],
                ['item' => 'serving_staff', 'included' => false],
                ['item' => 'gratuity', 'included' => false],
                ['item' => 'vat', 'included' => false],
            ],
            'inclusionsNote' => ['es' => '', 'en' => ''],
        ], $response->json('data.studio.packages.0'));
        // Mariana no tiene biografía, fotos, ni los 3 paquetes: la API calcula la lista con las reglas de publicación.
        $this->assertSame([
            'issues' => ['bio_too_short', 'missing_gallery_photos', 'package_count_out_of_range'],
            'invalidPackages' => [],
            'ready' => false,
        ], $response->json('data.readiness'));
        // El dinero viaja en centavos enteros (nunca "1500.00").
        $this->assertStringContainsString('"priceCents":150000', (string) $response->getContent());
    }

    public function test_el_estudio_de_quien_no_es_aliado_es_null(): void
    {
        $this->asDiner();

        $this->getJson(self::API.'/studio')->assertOk()->assertExactJson(['data' => ['studio' => null, 'readiness' => null]]);
    }

    public function test_el_estudio_de_un_perfil_completo_esta_listo_para_publicarse(): void
    {
        $this->completeProfile();
        $this->asDiego();

        $this->getJson(self::API.'/studio')
            ->assertOk()
            ->assertJsonPath('data.readiness', ['issues' => [], 'invalidPackages' => [], 'ready' => true])
            ->assertJsonPath('data.studio.publishedAt', null)
            ->assertJsonCount(3, 'data.studio.packages')
            ->assertJsonCount(3, 'data.studio.galleryPaths');
    }

    // ---- PATCH /ally/profile -------------------------------------------------------------------

    public function test_actualiza_el_perfil_y_dice_si_se_despublico(): void
    {
        $this->asDiego();
        $this->patchJson(self::API.'/profile', $this->profileBody())
            ->assertOk()
            ->assertExactJson(['data' => ['unpublished' => false]]);
        $this->assertSame('[en] Coctelería de autor', $this->studio()->headline->en);
        $this->assertSame(['Español', 'English'], $this->studio()->languages);

        // Mariana está publicada pero incompleta: cualquier cambio la despublica.
        $this->asMariana();
        $this->patchJson(self::API.'/profile', $this->profileBody(['retranslate' => true]))
            ->assertOk()
            ->assertExactJson(['data' => ['unpublished' => true]]);
        $this->assertNull($this->studio($this->world->allyUserId)->publishedAt);
    }

    public function test_el_perfil_rechaza_reglas_de_negocio_y_forma(): void
    {
        $this->asDiego();

        $this->assertApiError($this->patchJson(self::API.'/profile', $this->profileBody(['maxEventsPerWeek' => 0])), 422, 'validation_failed');
        $this->assertApiError(
            $this->patchJson(self::API.'/profile', $this->profileBody(['zoneIds' => ['00000000-0000-4000-8000-0000000000ff']])),
            422,
            'validation_failed',
        );

        $shape = $this->patchJson(self::API.'/profile', $this->profileBody(['maxEventsPerWeek' => 'tres', 'headline' => 'texto']));
        $this->assertApiError($shape, 422, 'validation_failed');
        $this->assertEqualsCanonicalizing(['maxEventsPerWeek', 'headline', 'headline.es', 'headline.en'], array_keys($shape->json('error.details.fields')));
        $this->assertSame('Cocina de autor', $this->studio()->headline->es);
    }

    // ---- PUT /ally/payout-account --------------------------------------------------------------

    public function test_guarda_la_clabe_con_digito_verificador(): void
    {
        $this->asDiego();

        $this->assertApiError($this->putJson(self::API.'/payout-account', ['clabe' => '002010077777777772']), 422, 'invalid_clabe');
        $this->putJson(self::API.'/payout-account', ['clabe' => '0020 1007 7777 7777 71'])->assertOk()->assertExactJson(['data' => null]);
        $this->assertSame(self::CLABE, $this->studio()->clabe);
        $this->assertApiError($this->putJson(self::API.'/payout-account', []), 422, 'validation_failed');
    }

    // ---- POST /ally/dishes y DELETE /ally/dishes/{id} ------------------------------------------

    public function test_crea_edita_y_archiva_platillos(): void
    {
        $this->asDiego();

        $dishId = $this->postJson(self::API.'/dishes', self::dishBody())->assertOk()->json('data.dishId');
        $this->assertIsString($dishId);
        $this->assertSame(['dishId'], array_keys($this->postJson(self::API.'/dishes', self::dishBody(['dishId' => $dishId]))->json('data')));
        $this->assertSame('[en] Pescado zarandeado', $this->studio()->dishes[0]->name->en);

        $this->deleteJson(self::API."/dishes/{$dishId}")->assertOk()->assertExactJson(['data' => ['unpublished' => false]]);
        $this->assertSame([], $this->studio()->dishes);
        $this->assertApiError($this->deleteJson(self::API."/dishes/{$dishId}"), 404, 'not_found');
    }

    public function test_los_platillos_rechazan_nombre_vacio_platillos_ajenos_y_categorias_desconocidas(): void
    {
        $this->asDiego();

        // "  " llega como null (el middleware recorta y vacía): el caso de uso decide que falta el nombre.
        $this->assertApiError($this->postJson(self::API.'/dishes', self::dishBody(['name' => ['es' => '  ', 'en' => '']])), 422, 'validation_failed');
        $this->assertApiError($this->postJson(self::API.'/dishes', self::dishBody(['dishId' => $this->world->mainDishIds[0]])), 404, 'not_found');
        $this->assertApiError($this->deleteJson(self::API."/dishes/{$this->world->mainDishIds[0]}"), 404, 'not_found');

        $shape = $this->postJson(self::API.'/dishes', self::dishBody(['category' => 'pastel']));
        $this->assertApiError($shape, 422, 'validation_failed');
        $this->assertSame(['category'], array_keys($shape->json('error.details.fields')));
    }

    // ---- PUT /ally/packages y DELETE /ally/packages/{id} ---------------------------------------

    public function test_crea_edita_y_archiva_paquetes(): void
    {
        $dishIds = $this->threeDishes();
        $this->asDiego();

        $packageId = $this->putJson(self::API.'/packages', self::packageBody($dishIds))->assertOk()->json('data.packageId');
        $this->assertIsString($packageId);
        $package = $this->studio()->packages[0];
        $this->assertSame($packageId, $package->id);
        $this->assertSame('[en] Paquete clásico', $package->name->en);
        $this->assertSame([150_000, 130_000], [$package->tiers[0]->priceCents, $package->tiers[1]->priceCents]);

        $this->putJson(self::API.'/packages', self::packageBody($dishIds, ['packageId' => $packageId, 'durationMinutes' => 240]))
            ->assertOk()
            ->assertExactJson(['data' => ['packageId' => $packageId]]);
        $this->assertSame(240, $this->studio()->packages[0]->durationMinutes);

        $this->deleteJson(self::API."/packages/{$packageId}")->assertOk()->assertExactJson(['data' => ['unpublished' => false]]);
        $this->assertSame([], $this->studio()->packages);
    }

    public function test_los_paquetes_rechazan_escalones_invalidos_paquetes_archivados_o_ajenos_y_cuerpos_mal_formados(): void
    {
        $dishIds = $this->threeDishes();
        $this->asDiego();

        $this->assertApiError($this->putJson(self::API.'/packages', self::packageBody($dishIds, [
            'tiers' => [['minGuests' => 2, 'maxGuests' => 3, 'priceCents' => 1000], ['minGuests' => 5, 'maxGuests' => 8, 'priceCents' => 900]],
        ])), 422, 'price_tiers_invalid');
        $this->assertApiError($this->putJson(self::API.'/packages', self::packageBody($dishIds, ['courses' => []])), 422, 'package_invalid');

        // Un paquete archivado no se edita (no revive) y uno ajeno tampoco.
        $packageId = $this->putJson(self::API.'/packages', self::packageBody($dishIds))->assertOk()->json('data.packageId');
        $this->deleteJson(self::API."/packages/{$packageId}")->assertOk();
        $this->assertApiError($this->putJson(self::API.'/packages', self::packageBody($dishIds, ['packageId' => $packageId])), 404, 'not_found');
        $this->assertApiError($this->putJson(self::API.'/packages', self::packageBody($dishIds, ['packageId' => $this->world->packageId])), 404, 'not_found');
        $this->assertApiError($this->deleteJson(self::API."/packages/{$this->world->packageId}"), 404, 'not_found');
        $this->assertSame([], $this->studio()->packages);

        // Forma: el precio es un entero en centavos (nunca pesos con decimales) y los platillos van por UUID.
        $shape = $this->putJson(self::API.'/packages', self::packageBody($dishIds, [
            'tiers' => [['minGuests' => 2, 'maxGuests' => 8, 'priceCents' => 1300.5]],
            'courses' => [['name' => ['es' => 'Entrada', 'en' => ''], 'mode' => 'todo', 'chooseCount' => null, 'dishIds' => ['no-es-uuid']]],
        ]));
        $this->assertApiError($shape, 422, 'validation_failed');
        $this->assertEqualsCanonicalizing(
            ['tiers.0.priceCents', 'courses.0.mode', 'courses.0.dishIds.0'],
            array_keys($shape->json('error.details.fields')),
        );
    }

    public function test_guarda_que_incluye_y_que_no_con_su_nota_y_rechaza_conceptos_fuera_de_la_lista(): void
    {
        $dishIds = $this->threeDishes();
        $this->asDiego();

        $inclusions = [
            'groceries' => true, 'onsite_service' => true, 'kitchen_cleanup' => false, 'cooking_equipment' => true,
            'tableware' => true, 'beverages' => false, 'serving_staff' => false, 'gratuity' => false, 'vat' => false,
        ];
        $packageId = $this->putJson(self::API.'/packages', self::packageBody($dishIds, [
            'inclusions' => $inclusions,
            'inclusionsNote' => ['es' => 'Vajilla para 8', 'en' => ''],
        ]))->assertOk()->json('data.packageId');

        $response = $this->getJson(self::API.'/studio')->assertOk();
        $package = $response->json('data.studio.packages.0');
        $this->assertSame($packageId, $package['id']);
        $this->assertSame(
            $inclusions,
            array_combine(array_column($package['inclusions'], 'item'), array_column($package['inclusions'], 'included')),
        );
        $this->assertSame(['es' => 'Vajilla para 8', 'en' => '[en] Vajilla para 8'], $package['inclusionsNote']);

        // Un cuerpo sin inclusiones (cliente anterior) no las borra.
        $this->putJson(self::API.'/packages', self::packageBody($dishIds, ['packageId' => $packageId]))->assertOk();
        $this->assertTrue($this->studio()->packages[0]->inclusions->includes(PackageInclusion::Tableware));

        // Forma: solo conceptos de la lista cerrada y booleanos.
        $shape = $this->putJson(self::API.'/packages', self::packageBody($dishIds, [
            'packageId' => $packageId,
            'inclusions' => ['groceries' => 'tal vez', 'helicopter' => true],
        ]));
        $this->assertApiError($shape, 422, 'validation_failed');
        $this->assertEqualsCanonicalizing(['inclusions', 'inclusions.groceries'], array_keys($shape->json('error.details.fields')));
    }

    public function test_archivar_el_paquete_de_un_perfil_publicado_e_incompleto_lo_despublica(): void
    {
        $this->asMariana();

        $this->deleteJson(self::API."/packages/{$this->world->packageId}")->assertOk()->assertExactJson(['data' => ['unpublished' => true]]);
        $this->assertNull($this->studio($this->world->allyUserId)->publishedAt);
    }

    // ---- PUT /ally/availability ----------------------------------------------------------------

    public function test_guarda_la_disponibilidad_y_rechaza_horarios_invalidos(): void
    {
        $this->asDiego();
        $body = [
            'windows' => [['isoWeekday' => 5, 'startMinute' => 1020, 'endMinute' => 1380], ['isoWeekday' => 6, 'startMinute' => 720, 'endMinute' => 1440]],
            'blockedDates' => ['2027-12-25', '2027-01-01'],
        ];

        $this->putJson(self::API.'/availability', $body)->assertOk()->assertExactJson(['data' => ['unpublished' => false]]);
        $this->assertSame(['2027-01-01', '2027-12-25'], $this->studio()->blockedDates);
        $this->assertCount(2, $this->studio()->windows);

        $this->assertApiError($this->putJson(self::API.'/availability', [
            'windows' => [['isoWeekday' => 1, 'startMinute' => 600, 'endMinute' => 800], ['isoWeekday' => 1, 'startMinute' => 700, 'endMinute' => 900]],
            'blockedDates' => [],
        ]), 422, 'availability_invalid');
        $this->assertApiError($this->putJson(self::API.'/availability', ['windows' => [], 'blockedDates' => ['2027-02-30']]), 422, 'availability_invalid');
        $this->assertApiError($this->putJson(self::API.'/availability', ['windows' => [['isoWeekday' => 'lunes']]]), 422, 'validation_failed');
        $this->assertCount(2, $this->studio()->windows);
    }

    public function test_dejar_sin_horario_un_perfil_publicado_lo_despublica(): void
    {
        $this->completeProfile();
        $this->asDiego();
        $this->postJson(self::API.'/publish')->assertOk();

        $this->putJson(self::API.'/availability', ['windows' => [], 'blockedDates' => []])
            ->assertOk()
            ->assertExactJson(['data' => ['unpublished' => true]]);
    }

    // ---- POST /ally/gallery y DELETE /ally/gallery ---------------------------------------------

    public function test_sube_una_foto_real_por_multipart_y_la_borra(): void
    {
        $this->asDiego();

        $response = $this->post(self::API.'/gallery', ['file' => UploadedFile::fake()->image('foto.png', 40, 30)], ['Accept' => 'application/json']);

        $response->assertOk();
        $this->assertSame(['path'], array_keys($response->json('data')));
        $path = (string) $response->json('data.path');
        $this->assertMatchesRegularExpression('#^'.preg_quote($this->world->otherAllyUserId, '#').'/gallery-[0-9a-f-]{36}\.png$#', $path);
        $this->assertTrue($this->fakes->storage->has(StorageBucket::AllyMedia, $path));
        $this->assertSame([$path], $this->studio()->galleryPaths);

        // Un JPEG también (la extensión sale de la firma real).
        $jpeg = $this->post(self::API.'/gallery', ['file' => UploadedFile::fake()->image('foto.jpg')], ['Accept' => 'application/json']);
        $this->assertStringEndsWith('.jpg', (string) $jpeg->assertOk()->json('data.path'));

        $this->deleteJson(self::API.'/gallery', ['path' => $path])->assertOk()->assertExactJson(['data' => ['unpublished' => false]]);
        $this->assertFalse($this->fakes->storage->has(StorageBucket::AllyMedia, $path));
        $this->assertApiError($this->deleteJson(self::API.'/gallery', ['path' => $path]), 404, 'not_found');
        $this->assertApiError($this->deleteJson(self::API.'/gallery', []), 422, 'validation_failed');
    }

    public function test_una_foto_con_firma_falsa_o_sin_archivo_es_upload_invalid(): void
    {
        $this->asDiego();

        // Se llama .png y dice ser image/png, pero sus bytes son un PDF.
        $fake = UploadedFile::fake()->createWithContent('foto.png', self::PDF.'1.7 no soy una imagen');
        $this->assertApiError($this->post(self::API.'/gallery', ['file' => $fake], ['Accept' => 'application/json']), 422, 'upload_invalid');
        $this->assertApiError($this->post(self::API.'/gallery', [], ['Accept' => 'application/json']), 422, 'upload_invalid');
        $this->assertApiError(
            $this->post(self::API.'/gallery', ['file' => UploadedFile::fake()->create('enorme.png', 9 * 1024, 'image/png')], ['Accept' => 'application/json']),
            422,
            'upload_invalid',
        );
        $this->assertSame([], $this->studio()->galleryPaths);
        $this->assertSame([], $this->fakes->storage->files);
    }

    public function test_si_el_almacenamiento_falla_responde_upload_failed(): void
    {
        $this->asDiego();
        $this->fakes->storage->failUploads = true;

        $this->assertApiError($this->post(self::API.'/gallery', ['file' => UploadedFile::fake()->image('foto.png')], ['Accept' => 'application/json']), 502, 'upload_failed');
    }

    // ---- PUT /ally/avatar ----------------------------------------------------------------------

    public function test_la_foto_de_perfil_llega_como_post_con_method_put_y_reemplaza_a_la_anterior(): void
    {
        $this->asDiego();

        // Como la manda el front: multipart por POST con `_method=PUT`.
        $first = $this->post(self::API.'/avatar', ['_method' => 'PUT', 'file' => UploadedFile::fake()->image('yo.png')], ['Accept' => 'application/json']);
        $firstPath = (string) $first->assertOk()->json('data.path');
        $this->assertMatchesRegularExpression('#^'.preg_quote($this->world->otherAllyUserId, '#').'/avatar-[0-9a-f-]{36}\.png$#', $firstPath);

        // …o con el encabezado `X-HTTP-Method-Override`.
        $second = $this->call(
            'POST',
            self::API.'/avatar',
            [],
            [],
            ['file' => UploadedFile::fake()->image('yo.webp')],
            ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_HTTP_METHOD_OVERRIDE' => 'PUT'],
        );
        $secondPath = (string) $second->assertOk()->json('data.path');

        $this->assertSame($secondPath, $this->studio()->avatarPath);
        $this->assertFalse($this->fakes->storage->has(StorageBucket::AllyMedia, $firstPath));
        $this->assertTrue($this->fakes->storage->has(StorageBucket::AllyMedia, $secondPath));

        $fake = UploadedFile::fake()->createWithContent('yo.png', 'GIF89a no es un formato permitido');
        $this->assertApiError($this->post(self::API.'/avatar', ['_method' => 'PUT', 'file' => $fake], ['Accept' => 'application/json']), 422, 'upload_invalid');
        $this->assertSame($secondPath, $this->studio()->avatarPath);
    }

    // ---- POST /ally/publish y POST /ally/unpublish ---------------------------------------------

    public function test_publicar_un_perfil_incompleto_falla_con_publish_blocked_y_dice_que_falta(): void
    {
        $this->asDiego();

        $response = $this->postJson(self::API.'/publish');

        $this->assertApiError($response, 422, 'publish_blocked');
        $this->assertSame([
            'issues' => ['bio_too_short', 'missing_gallery_photos', 'package_count_out_of_range', 'no_payout_account'],
            'invalidPackages' => [],
        ], $response->json('error.details'));
    }

    public function test_publica_y_despublica_un_perfil_completo(): void
    {
        $this->completeProfile();
        $this->asDiego();

        $this->postJson(self::API.'/publish')->assertOk()->assertExactJson(['data' => null]);
        $this->getJson(self::API.'/studio')->assertJsonPath('data.studio.publishedAt', '2027-01-10T18:00:00.000Z');
        $this->assertContains('diego-salazar', $this->catalogSlugs());

        $this->postJson(self::API.'/unpublish')->assertOk()->assertExactJson(['data' => null]);
        $this->assertNull($this->studio()->publishedAt);
        $this->assertNotContains('diego-salazar', $this->catalogSlugs());
    }

    public function test_un_perfil_oculto_por_el_equipo_no_se_puede_publicar(): void
    {
        $this->completeProfile();
        DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->update(['status' => 'hidden']);
        $this->asDiego();

        $this->assertApiError($this->postJson(self::API.'/publish'), 403, 'forbidden');
        $this->postJson(self::API.'/unpublish')->assertOk();
    }

    /** @return list<string> */
    private function catalogSlugs(): array
    {
        return array_map(static fn ($ally): string => $ally->slug, $this->app->make(CatalogReader::class)->search(new CatalogFilters));
    }
}
