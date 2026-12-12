<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\Ports\ClaimRepository;
use App\Application\Ports\ClaimStatus;
use App\Application\Ports\NewClaim;
use App\Application\Ports\NewPayout;
use App\Application\Ports\NewReview;
use App\Application\Ports\PayoutRepository;
use App\Application\Ports\ReviewRepository;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\MySqlClaimRepository;
use App\Infrastructure\Persistence\MySqlPayoutRepository;
use App\Infrastructure\Persistence\MySqlReviewRepository;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * Reseñas, reclamaciones y liquidaciones (`MySqlReviewRepository`, `MySqlClaimRepository`, `MySqlPayoutRepository`).
 * Comportamiento esperado: `tests/integration/reviews-claims-payouts.test.ts`.
 */
final class MySqlReviewClaimPayoutRepositoriesTest extends IntegrationTestCase
{
    use BackOfficeFixtures;

    private World $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
    }

    public function test_los_proveedores_enlazan_los_adaptadores_de_mysql(): void
    {
        $this->assertInstanceOf(MySqlReviewRepository::class, $this->app->make(ReviewRepository::class));
        $this->assertInstanceOf(MySqlClaimRepository::class, $this->app->make(ClaimRepository::class));
        $this->assertInstanceOf(MySqlPayoutRepository::class, $this->app->make(PayoutRepository::class));
    }

    public function test_una_resena_por_reserva_y_el_administrador_la_oculta_o_la_muestra(): void
    {
        $reviews = $this->app->make(ReviewRepository::class);
        $booking = $this->insertBooking($this->world, 'completed', Time::hoursFromNow(-5));
        $other = $this->insertBooking($this->world, 'completed', Time::hoursFromNow(-4));

        $reviews->create(new NewReview($booking['id'], $this->world->allyId, $this->world->dinerId, 4, 'Muy bien'));

        $this->assertTrue($reviews->existsForBooking($booking['id']));
        $this->assertFalse($reviews->existsForBooking($other['id']));
        $row = DB::table('reviews')->where('booking_id', $booking['id'])->first();
        $this->assertNotNull($row);
        $this->assertSame([4, 'Muy bien', 1], [(int) $row->rating, $row->comment, (int) $row->visible]);
        $this->assertSame(Sql::dateTime(Time::now()), Sql::dateTime(Sql::requireDate($row->created_at)));

        $id = (string) $row->id;
        $this->assertTrue($reviews->setVisible($id, false));
        $this->assertTrue($reviews->setVisible($id, false)); // ya oculta: MySQL no cambia filas, pero existe
        $this->assertSame(0, (int) DB::table('reviews')->where('id', $id)->value('visible'));
        $this->assertTrue($reviews->setVisible($id, true));
        $this->assertSame(1, (int) DB::table('reviews')->where('id', $id)->value('visible'));
        $this->assertFalse($reviews->setVisible('00000000-0000-4000-b000-000000000999', false));

        $this->expectException(QueryException::class);
        $reviews->create(new NewReview($booking['id'], $this->world->allyId, $this->world->dinerId, 5, null));
    }

    public function test_abre_busca_y_resuelve_reclamaciones(): void
    {
        $claims = $this->app->make(ClaimRepository::class);
        $first = $this->insertBooking($this->world, 'completed', Time::hoursFromNow(-1));
        $second = $this->insertBooking($this->world, 'completed', Time::hoursFromNow(-2));
        $third = $this->insertBooking($this->world, 'completed', Time::hoursFromNow(-3));

        $created = $claims->create(new NewClaim(
            id: '00000000-0000-4000-b000-000000000201',
            bookingId: $first['id'],
            openedBy: $this->world->dinerId,
            type: ClaimType::Health,
            description: 'Dos invitados se intoxicaron.',
            evidencePaths: ['claims/1/foto.jpg', 'claims/1/receta.pdf'],
        ));
        $this->insertClaim($this->world, $second['id'], 'resolved');

        $this->assertSame(ClaimStatus::Open, $created->status);
        $this->assertEquals($created, $claims->findById($created->id));
        $this->assertSame(['claims/1/foto.jpg', 'claims/1/receta.pdf'], $claims->findById($created->id)?->evidencePaths);
        $this->assertNull($claims->findById('00000000-0000-4000-b000-000000000999'));

        $this->assertSame([$first['id'] => true], $claims->openBookingIds([$first['id'], $second['id'], $third['id']]));
        $this->assertSame([], $claims->openBookingIds([]));

        $this->clock->advanceHours(3);
        $claims->resolve($created->id, 'Se reembolsó la mitad', $this->world->adminId, Time::hoursFromNow(2));

        $resolved = $claims->findById($created->id);
        $this->assertSame(ClaimStatus::Resolved, $resolved?->status);
        $this->assertSame('Se reembolsó la mitad', $resolved->resolution);
        $row = DB::table('claims')->where('id', $created->id)->first();
        $this->assertNotNull($row);
        $this->assertSame($this->world->adminId, $row->resolved_by);
        $this->assertEquals(Time::hoursFromNow(2), Sql::toDate($row->resolved_at));
        $this->assertEquals($this->clock->now(), Sql::toDate($row->updated_at));
        $this->assertSame([], $claims->openBookingIds([$first['id']]));
    }

    public function test_una_reserva_solo_se_liquida_una_vez_y_la_liquidacion_es_todo_o_nada(): void
    {
        $payouts = $this->app->make(PayoutRepository::class);
        $a = $this->insertBooking($this->world, 'completed', Time::hoursFromNow(-60));
        $b = $this->insertBooking($this->world, 'completed', Time::hoursFromNow(-50));
        $c = $this->insertBooking($this->world, 'completed', Time::hoursFromNow(-49));

        $payouts->create($this->payout('00000000-0000-4000-b000-000000000301', [$a['id'], $b['id']], 1_279_200));

        $row = DB::table('payouts')->where('id', '00000000-0000-4000-b000-000000000301')->first();
        $this->assertNotNull($row);
        $this->assertSame([1_279_200, 'SPEI-998877', $this->world->adminId], [(int) $row->amount_cents, $row->transfer_reference, $row->registered_by]);
        $this->assertEquals(Time::now(), Sql::toDate($row->paid_at));
        $this->assertEqualsCanonicalizing(
            [$a['id'], $b['id']],
            DB::table('payout_bookings')->where('payout_id', '00000000-0000-4000-b000-000000000301')->pluck('booking_id')->all(),
        );

        try {
            $payouts->create($this->payout('00000000-0000-4000-b000-000000000302', [$c['id'], $b['id']], 1_279_200));
            $this->fail('La reserva ya liquidada debió rechazarse');
        } catch (QueryException) {
            // La llave única de payout_bookings la rechaza y no queda el pago a medias.
        }
        $this->assertSame(1, DB::table('payouts')->count());
        $this->assertSame(0, DB::table('payout_bookings')->where('booking_id', $c['id'])->count());

        $payouts->create($this->payout('00000000-0000-4000-b000-000000000303', [$c['id']], 639_600));
        $this->assertSame(3, DB::table('payout_bookings')->count());
    }

    /** @param  list<string>  $bookingIds */
    private function payout(string $id, array $bookingIds, int $cents): NewPayout
    {
        return new NewPayout(
            id: $id,
            allyId: $this->world->allyId,
            amount: Money::fromCents($cents),
            paidAt: Time::now(),
            transferReference: 'SPEI-998877',
            registeredBy: $this->world->adminId,
            bookingIds: $bookingIds,
        );
    }
}
