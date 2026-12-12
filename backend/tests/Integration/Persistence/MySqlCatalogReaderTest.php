<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\CatalogFilters;
use App\Application\ReadModels\CourseView;
use App\Application\ReadModels\PublicSlug;
use App\Application\ReadModels\RatingSummary;
use App\Application\ReadModels\ZoneSummary;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Pricing\PriceTier;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\MySqlCatalogReader;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\World;

/**
 * Catálogo público (equivale a `tests/integration/catalog.test.ts`, mismos escenarios) más el contexto de reserva.
 */
final class MySqlCatalogReaderTest extends IntegrationTestCase
{
    private World $world;

    private MySqlCatalogReader $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        $this->catalog = $this->app->make(MySqlCatalogReader::class);
    }

    // ---- catálogo de aliados ---------------------------------------------------------------

    public function test_lista_solo_aliados_aprobados_con_su_rango_de_precios_desde_hasta(): void
    {
        $list = $this->catalog->search(new CatalogFilters(type: AllyType::Chef, guests: 6));
        $mariana = $list[0] ?? null;

        $this->assertSame('mariana-ortega', $mariana?->slug);
        $this->assertSame(130_000, $mariana->priceRange?->from->cents);
        $this->assertSame(150_000, $mariana->priceRange->to->cents);
        $this->assertSame(['sayulita'], array_map(static fn (ZoneSummary $z): string => $z->slug, $mariana->zones));

        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['status' => 'pending']);
        $this->assertSame(['diego-salazar'], $this->slugs(new CatalogFilters(type: AllyType::Chef)));
    }

    public function test_un_aliado_sin_paquetes_aparece_sin_rango_de_precios(): void
    {
        $diego = $this->find($this->catalog->search(new CatalogFilters), 'diego-salazar');

        $this->assertNotNull($diego);
        $this->assertNull($diego->priceRange);
    }

    public function test_filtra_por_tipo_zona_y_cocina(): void
    {
        $this->assertSame([], $this->slugs(new CatalogFilters(type: AllyType::Sommelier)));
        $this->assertSame(['diego-salazar', 'mariana-ortega'], $this->slugs(new CatalogFilters(zoneSlug: 'sayulita')));
        $this->assertSame([], $this->slugs(new CatalogFilters(zoneSlug: 'puerto-vallarta')));

        $cuisineId = (string) DB::table('cuisines')->where('slug', 'mariscos')->value('id');
        DB::table('ally_cuisines')->insert(['ally_id' => $this->world->allyId, 'cuisine_id' => $cuisineId]);
        $this->assertSame(['mariana-ortega'], $this->slugs(new CatalogFilters(cuisineSlug: 'mariscos')));
    }

    public function test_el_filtro_de_invitados_exige_un_paquete_que_admita_ese_numero(): void
    {
        $this->assertSame(['mariana-ortega'], $this->slugs(new CatalogFilters(guests: 2)));
        $this->assertSame(['mariana-ortega'], $this->slugs(new CatalogFilters(guests: 10)));
        $this->assertSame([], $this->slugs(new CatalogFilters(guests: 11)));
        $this->assertSame([], $this->slugs(new CatalogFilters(guests: 1)));
    }

    public function test_el_filtro_de_fecha_excluye_a_quien_no_trabaja_ese_dia_o_lo_bloqueo(): void
    {
        // 2027-02-09 es martes (isoWeekday 2): ambos aliados tienen ventana todos los días.
        $this->assertSame(['diego-salazar', 'mariana-ortega'], $this->slugs(new CatalogFilters(date: '2027-02-09')));

        DB::table('availability_windows')->where('ally_id', $this->world->otherAllyId)->where('iso_weekday', 2)->delete();
        $this->assertSame(['mariana-ortega'], $this->slugs(new CatalogFilters(date: '2027-02-09')));

        DB::table('availability_blocks')->insert(['ally_id' => $this->world->allyId, 'blocked_on' => '2027-02-09', 'reason' => null]);
        $this->assertSame([], $this->slugs(new CatalogFilters(date: '2027-02-09')));
        $this->assertSame(['diego-salazar', 'mariana-ortega'], $this->slugs(new CatalogFilters(date: '2027-02-10')));
    }

    public function test_el_filtro_de_precio_compara_contra_el_rango_de_los_paquetes(): void
    {
        $this->assertSame([], $this->slugs(new CatalogFilters(guests: 6, maxPricePerPerson: Money::pesos(1200))));
        $this->assertSame(['mariana-ortega'], $this->slugs(new CatalogFilters(guests: 6, maxPricePerPerson: Money::pesos(1300))));
        $this->assertSame([], $this->slugs(new CatalogFilters(guests: 6, minPricePerPerson: Money::pesos(1600))));
        $this->assertSame(['mariana-ortega'], $this->slugs(new CatalogFilters(guests: 6, minPricePerPerson: Money::pesos(1500))));
    }

    public function test_combinar_filtros_devuelve_solo_a_quien_cumple_todos(): void
    {
        $this->assertSame(['mariana-ortega'], $this->slugs(new CatalogFilters(
            type: AllyType::Chef,
            zoneSlug: 'sayulita',
            guests: 6,
            date: '2027-02-09',
            maxPricePerPerson: Money::pesos(1400),
        )));
        $this->assertSame([], $this->slugs(new CatalogFilters(
            type: AllyType::Chef,
            zoneSlug: 'sayulita',
            guests: 6,
            date: '2027-02-09',
            maxPricePerPerson: Money::pesos(1000),
        )));
    }

    public function test_puede_excluir_a_un_aliado_recomendacion_de_alternativas_y_paginar(): void
    {
        $this->assertSame(['diego-salazar'], $this->slugs(new CatalogFilters(excludeAllyId: $this->world->allyId)));
        $this->assertCount(1, $this->catalog->search(new CatalogFilters(limit: 1, offset: 1)));
    }

    public function test_ordena_por_calificacion_y_calcula_el_promedio_con_las_resenas_visibles(): void
    {
        $booking = $this->seedReviewableBooking();
        $this->insertReview('00000000-0000-4000-c000-000000000001', $booking, $this->world->otherAllyId, 5, 'Excelente');

        $list = $this->catalog->search(new CatalogFilters);

        $this->assertSame('diego-salazar', $list[0]->slug ?? null);
        $this->assertEquals(new RatingSummary(5.0, 1), $list[0]->rating);
        $this->assertNull($list[1]->rating ?? null);
    }

    // ---- perfil público --------------------------------------------------------------------

    public function test_el_perfil_incluye_paquetes_con_tiempos_platillos_y_escalones_de_precio(): void
    {
        $profile = $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega');

        $this->assertNotNull($profile);
        $this->assertSame('Mariana Ortega', $profile->displayName);
        $this->assertSame(150_000, $profile->priceRange?->to->cents);
        $this->assertCount(1, $profile->packages);

        $pkg = $profile->packages[0];
        $this->assertEquals(new LocalizedText('Paquete VIP', 'VIP Package'), $pkg->name);
        $this->assertSame(
            [[2, 4, 150_000], [5, 10, 130_000]],
            array_map(static fn (PriceTier $t): array => [$t->minGuests, $t->maxGuests, $t->pricePerPerson->cents], $pkg->tiers),
        );
        $this->assertSame(
            [['Entrada', 'all_included', null, 1], ['Plato fuerte', 'choose_n', 1, 2], ['Postre', 'choose_n', 1, 2]],
            array_map(static fn (CourseView $c): array => [$c->name->es, $c->mode->value, $c->chooseCount, count($c->dishes)], $pkg->courses),
        );
    }

    public function test_muestra_resenas_con_nombre_de_pila_e_inicial_del_apellido_y_oculta_las_moderadas(): void
    {
        $booking = $this->seedReviewableBooking();
        $this->insertReview('00000000-0000-4000-c000-000000000001', $booking, $this->world->allyId, 4, 'Muy rico');

        $reviews = $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega')?->reviews ?? [];
        $this->assertCount(1, $reviews);
        $this->assertSame(4, $reviews[0]->rating);
        $this->assertSame('Muy rico', $reviews[0]->comment);
        $this->assertSame('Valeria M.', $reviews[0]->reviewerName);

        DB::table('reviews')->update(['visible' => false]);
        $this->assertSame([], $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega')?->reviews);
    }

    public function test_el_perfil_no_existe_para_aliados_no_aprobados_de_otro_tipo_o_con_slug_desconocido(): void
    {
        $this->assertNull($this->catalog->getProfile(AllyType::Sommelier, 'mariana-ortega'));
        $this->assertNull($this->catalog->getProfile(AllyType::Chef, 'no-existe'));

        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['status' => 'hidden']);
        $this->assertNull($this->catalog->getProfile(AllyType::Chef, 'mariana-ortega'));
    }

    public function test_publica_los_slugs_de_aliados_aprobados_para_el_sitemap(): void
    {
        $list = $this->catalog->listPublicSlugs();

        $this->assertSame(['diego-salazar', 'mariana-ortega'], array_map(static fn (PublicSlug $s): string => $s->slug, $list));
        $this->assertSame(AllyType::Chef, $list[0]->type);
    }

    // ---- referencias -----------------------------------------------------------------------

    public function test_lista_zonas_y_cocinas_del_seed(): void
    {
        $this->assertContains('puerto-vallarta', array_map(static fn (ZoneSummary $z): string => $z->slug, $this->catalog->listZones()));
        $this->assertGreaterThan(0, count($this->catalog->listCuisines()));
    }

    // ---- Adicionales del port a MySQL ------------------------------------------------------

    public function test_un_aliado_aprobado_pero_sin_publicar_no_aparece_en_el_catalogo(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['published_at' => null]);

        $this->assertSame(['diego-salazar'], $this->slugs(new CatalogFilters));
        $this->assertNull($this->catalog->getProfile(AllyType::Chef, 'mariana-ortega'));
        $this->assertSame(['diego-salazar'], array_map(static fn (PublicSlug $s): string => $s->slug, $this->catalog->listPublicSlugs()));
    }

    public function test_el_rango_de_precios_ignora_los_paquetes_inactivos(): void
    {
        DB::table('packages')->where('id', $this->world->packageId)->update(['active' => false]);

        $mariana = $this->find($this->catalog->search(new CatalogFilters), 'mariana-ortega');
        $this->assertNotNull($mariana);
        $this->assertNull($mariana->priceRange);
        $this->assertSame([], $this->slugs(new CatalogFilters(guests: 4)));
        $this->assertSame([], $this->catalog->getProfile(AllyType::Chef, 'mariana-ortega')?->packages);
    }

    public function test_el_contexto_de_reserva_trae_al_aliado_su_agenda_y_el_paquete_en_la_forma_del_dominio(): void
    {
        $w = $this->world;
        DB::table('availability_blocks')->insert(['ally_id' => $w->allyId, 'blocked_on' => '2027-02-14', 'reason' => 'Vacaciones']);
        // Sin publicar: el contexto existe igual (el caso de uso decide si se puede reservar).
        DB::table('ally_profiles')->where('id', $w->allyId)->update(['published_at' => null]);

        $context = $this->catalog->getBookingContext($w->allyId, $w->packageId);

        $this->assertNotNull($context);
        $this->assertSame($w->allyId, $context->ally->id);
        $this->assertSame($w->allyUserId, $context->ally->userId);
        $this->assertSame(AllyStatus::Approved, $context->ally->status);
        $this->assertFalse($context->ally->published);
        $this->assertSame('Mariana Ortega', $context->ally->displayName);
        $this->assertSame([$w->zoneId], $context->ally->zoneIds);
        $this->assertSame(['2027-02-14'], $context->ally->availability->blockedDates);
        $this->assertSame(5, $context->ally->availability->maxEventsPerWeek);
        $this->assertCount(7, $context->ally->availability->windows);
        $this->assertEquals(new WeeklyWindow(1, 600, 1440), $context->ally->availability->windows[0]);

        $pkg = $context->package;
        $this->assertSame($w->packageId, $pkg->id);
        $this->assertSame($w->allyId, $pkg->allyId);
        $this->assertSame(180, $pkg->durationMinutes);
        $this->assertSame([2, 10], [$pkg->minGuests, $pkg->maxGuests]);
        $this->assertTrue($pkg->active);
        $this->assertCount(2, $pkg->tiers);
        $this->assertSame([$w->starterCourseId, $w->mainCourseId, $w->dessertCourseId], array_map(static fn ($c): string => $c->id, $pkg->courses));
        $this->assertSame(CourseMode::ChooseN, $pkg->courses[1]->mode);
        $this->assertSame(1, $pkg->courses[1]->chooseCount);
        $this->assertSame($w->mainDishIds, $pkg->courses[1]->options);
    }

    public function test_el_contexto_de_reserva_no_existe_si_el_paquete_es_de_otro_aliado(): void
    {
        $this->assertNull($this->catalog->getBookingContext($this->world->otherAllyId, $this->world->packageId));
        $this->assertNull($this->catalog->getBookingContext('00000000-0000-4000-8000-999999999999', $this->world->packageId));
        $this->assertNull($this->catalog->getBookingContext($this->world->allyId, '00000000-0000-4000-8000-999999999999'));
    }

    // ---- Auxiliares ------------------------------------------------------------------------

    /**
     * @return list<string>
     */
    private function slugs(CatalogFilters $filters): array
    {
        $slugs = array_map(static fn (AllyListItem $a): string => $a->slug, $this->catalog->search($filters));
        sort($slugs);

        return $slugs;
    }

    /**
     * @param  list<AllyListItem>  $list
     */
    private function find(array $list, string $slug): ?AllyListItem
    {
        foreach ($list as $item) {
            if ($item->slug === $slug) {
                return $item;
            }
        }

        return null;
    }

    private function insertReview(string $id, string $bookingId, string $allyId, int $rating, string $comment): void
    {
        DB::table('reviews')->insert([
            'id' => $id, 'booking_id' => $bookingId, 'ally_id' => $allyId, 'reviewer_id' => $this->world->dinerId,
            'rating' => $rating, 'comment' => $comment, 'visible' => true, 'created_at' => '2026-12-02 00:00:00.000',
        ]);
    }

    /** Una reserva concluida mínima para colgarle reseñas (la reseña exige una reserva). */
    private function seedReviewableBooking(): string
    {
        $id = '00000000-0000-4000-8000-0000000000f1';
        DB::table('bookings')->insert([
            'id' => $id,
            'folio' => 'CCMX-REVIEW',
            'diner_id' => $this->world->dinerId,
            'ally_id' => $this->world->allyId,
            'package_id' => $this->world->packageId,
            'zone_id' => $this->world->zoneId,
            'starts_at' => '2026-12-01 02:00:00.000',
            'ends_at' => '2026-12-01 05:00:00.000',
            'address' => 'x',
            'guests' => 4,
            'dietary_restrictions' => null,
            'has_health_restrictions' => false,
            'sensitive_data_consent_at' => null,
            'notes' => null,
            'invoice' => null,
            'terms_version' => 'terms-test',
            'terms_accepted_at' => '2026-11-01 00:00:00.000',
            'price_per_person_cents' => 150_000,
            'total_cents' => 600_000,
            'commission_cents' => 108_000,
            'ally_payout_cents' => 492_000,
            'status' => 'completed',
            'acceptance_deadline' => '2026-11-02 00:00:00.000',
            'payment_deadline' => null,
            'non_refundable' => false,
            'checkout_url' => null,
            'rejection_reason' => null,
            'cancelled_at' => null,
            'cancelled_by' => null,
            'cancellation' => null,
            'reschedule_until' => null,
            'reminder_sent_at' => null,
            'accepted_at' => null,
            'paid_at' => null,
            'completed_at' => null,
            'settled_at' => null,
            'created_at' => '2026-11-01 00:00:00.000',
            'updated_at' => '2026-11-01 00:00:00.000',
            'version' => 1,
        ]);

        return $id;
    }
}
