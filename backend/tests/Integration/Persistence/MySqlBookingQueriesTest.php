<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\ReadModels\BookingView;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingSelection;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Locale;
use App\Domain\Shared\LocalizedText;
use App\Infrastructure\Persistence\MySqlBookingQueries;
use App\Infrastructure\Persistence\MySqlBookingRepository;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/** `MySqlBookingQueries`: vistas de reserva con comensal, aliado, paquete y zona, y su orden. */
final class MySqlBookingQueriesTest extends IntegrationTestCase
{
    use BookingFixtures;

    private World $world;

    private MySqlBookingQueries $queries;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        $this->queries = $this->app->make(MySqlBookingQueries::class);

        $w = $this->world;
        $repo = $this->app->make(MySqlBookingRepository::class);
        $repo->insert($this->aBooking($w, 1, [
            'status' => BookingStatus::Confirmed,
            'startsAt' => Time::daysFromNow(30),
            'createdAt' => Time::hoursFromNow(-2),
            'selections' => [new BookingSelection($w->mainCourseId, $w->mainDishIds[0])],
        ]));
        $repo->insert($this->aBooking($w, 2, ['startsAt' => Time::daysFromNow(20), 'createdAt' => Time::hoursFromNow(-1)]));
        $repo->insert($this->aBooking($w, 3, [
            'dinerId' => $w->otherDinerId,
            'status' => BookingStatus::Confirmed,
            'startsAt' => Time::daysFromNow(40),
            'createdAt' => Time::hoursFromNow(-3),
        ]));
    }

    public function test_la_vista_trae_comensal_aliado_paquete_zona_y_selecciones(): void
    {
        $w = $this->world;
        $view = $this->queries->getViewById(self::bookingId(1));

        $this->assertNotNull($view);
        $this->assertSame(self::folio(1), $view->booking->props->folio);
        $this->assertEquals([new BookingSelection($w->mainCourseId, $w->mainDishIds[0])], $view->booking->props->selections);
        $this->assertSame($w->dinerId, $view->diner->id);
        $this->assertSame('Valeria Moreno', $view->diner->fullName);
        $this->assertSame('valeria.moreno@example.test', $view->diner->email);
        $this->assertSame('+52 322 000 0000', $view->diner->phone);
        $this->assertSame(Locale::Es, $view->diner->locale);
        $this->assertSame($w->allyId, $view->ally->id);
        $this->assertSame($w->allyUserId, $view->ally->userId);
        $this->assertSame('Mariana Ortega', $view->ally->displayName);
        $this->assertSame('mariana-ortega', $view->ally->slug);
        $this->assertSame(AllyType::Chef, $view->ally->type);
        $this->assertSame('mariana.ortega@example.test', $view->ally->email);
        $this->assertEquals(new LocalizedText('Paquete VIP', 'VIP Package'), $view->package->name);
        $this->assertSame($w->packageId, $view->package->id);
        $this->assertSame($w->zoneId, $view->zone->id);
        $this->assertSame('sayulita', $view->zone->slug);
        $this->assertSame('Sayulita', $view->zone->name);

        $this->assertEquals($view, $this->queries->getViewByFolio(self::folio(1)));
        $this->assertSame(Locale::En, $this->queries->getViewById(self::bookingId(3))?->diner->locale);
    }

    public function test_devuelve_null_si_no_existe(): void
    {
        $this->assertNull($this->queries->getViewById(self::bookingId(99)));
        $this->assertNull($this->queries->getViewByFolio('CCMX-NOEXISTE'));
    }

    public function test_lista_las_reservas_del_comensal_de_la_mas_reciente_a_la_mas_antigua(): void
    {
        $this->assertSame([self::folio(2), self::folio(1)], $this->folioList($this->queries->listForDiner($this->world->dinerId)));
        $this->assertSame([self::folio(3)], $this->folioList($this->queries->listForDiner($this->world->otherDinerId)));
    }

    public function test_lista_las_reservas_del_aliado_por_su_cuenta_y_fecha_del_servicio_descendente(): void
    {
        $this->assertSame(
            [self::folio(3), self::folio(1), self::folio(2)],
            $this->folioList($this->queries->listForAllyUser($this->world->allyUserId)),
        );
        // El id del perfil no es el de la cuenta.
        $this->assertSame([], $this->queries->listForAllyUser($this->world->allyId));
        $this->assertSame([], $this->queries->listForAllyUser($this->world->otherAllyUserId));
    }

    public function test_lista_las_mas_recientes_con_limite_y_filtro_de_estado(): void
    {
        $this->assertSame([self::folio(2), self::folio(1)], $this->folioList($this->queries->listRecent(2)));
        $this->assertSame([self::folio(1), self::folio(3)], $this->folioList($this->queries->listRecent(10, BookingStatus::Confirmed)));
        $this->assertSame([], $this->queries->listRecent(10, BookingStatus::Settled));
    }

    public function test_sabe_si_la_reserva_ya_tiene_resena(): void
    {
        $this->assertFalse($this->queries->hasReview(self::bookingId(1)));

        DB::table('reviews')->insert([
            'id' => '00000000-0000-4000-c000-000000000001', 'booking_id' => self::bookingId(1), 'ally_id' => $this->world->allyId,
            'reviewer_id' => $this->world->dinerId, 'rating' => 5, 'comment' => null, 'visible' => true,
            'created_at' => '2027-01-10 18:00:00.000',
        ]);

        $this->assertTrue($this->queries->hasReview(self::bookingId(1)));
        $this->assertFalse($this->queries->hasReview(self::bookingId(2)));
    }

    /**
     * @param  list<BookingView>  $views
     * @return list<string>
     */
    private function folioList(array $views): array
    {
        return array_map(static fn (BookingView $v): string => $v->booking->props->folio, $views);
    }
}
