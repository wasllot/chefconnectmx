<?php

declare(strict_types=1);

namespace Tests\Feature\Panels;

use App\Application\UseCases\Bookings\AcceptBookingRequest;
use App\Application\UseCases\Bookings\AcceptBookingRequestInput;
use App\Application\UseCases\Bookings\RejectBookingRequest;
use App\Application\UseCases\Bookings\RejectBookingRequestInput;
use App\Application\UseCases\Claims\OpenClaim;
use App\Application\UseCases\Claims\OpenClaimInput;
use App\Application\UseCases\Money\RegisterPayout;
use App\Application\UseCases\Money\RegisterPayoutInput;
use App\Application\UseCases\Reviews\ModerateReview;
use App\Application\UseCases\Reviews\ModerateReviewInput;
use App\Application\UseCases\Reviews\SubmitReview;
use App\Application\UseCases\Reviews\SubmitReviewInput;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\MexicoTime;
use App\Http\Presenters\Json;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Support\Facades\DB;

/** Panel del aliado: Hoy, calendario, ganancias, estadísticas y reseñas, y quién puede ver qué. */
final class AllyPanelEndpointsTest extends PanelsApiTestCase
{
    private const BOM = "\xEF\xBB\xBF";

    private const READS = [
        '/panel/ally/summary',
        '/panel/ally/today',
        '/panel/ally/requests',
        '/panel/ally/calendar?from=2027-01-01&to=2027-01-31',
        '/panel/ally/earnings',
        '/panel/ally/earnings/export',
        '/panel/ally/stats',
        '/panel/ally/reviews',
    ];

    public function test_cada_aliado_ve_solo_su_panel_y_el_administrador_el_de_cualquiera(): void
    {
        foreach (self::READS as $path) {
            $separator = str_contains($path, '?') ? '&' : '?';
            $this->assertApiError($this->asGuest()->getJson(self::API.$path), 401, 'unauthenticated');
            $this->assertApiError($this->actingAsWorld('diner')->getJson(self::API.$path), 403, 'forbidden');
            $this->actingAsWorld('ally')->get(self::API.$path)->assertOk();
            $this->actingAsWorld('ally')->get(self::API.$path.$separator.'allyId='.$this->world->allyId)->assertOk();
            $this->assertApiError($this->actingAsWorld('otherAlly')->getJson(self::API.$path.$separator.'allyId='.$this->world->allyId), 403, 'forbidden');
            $this->actingAsWorld('otherAlly')->get(self::API.$path)->assertOk();
            $this->actingAsWorld('admin')->get(self::API.$path.$separator.'allyId='.$this->world->allyId)->assertOk();
            // El administrador sin `allyId` no tiene perfil de aliado propio.
            $this->assertApiError($this->actingAsWorld('admin')->getJson(self::API.$path), 404, 'not_found');
        }

        $this->actingAsWorld('admin')->getJson(self::API.'/panel/ally/today?allyId='.$this->world->otherAllyId)
            ->assertOk()->assertJsonPath('data.displayName', 'Diego Salazar');
        $this->assertApiError($this->getJson(self::API.'/panel/ally/today?allyId=00000000-0000-4000-9000-999999999999'), 404, 'not_found');
        $this->assertApiError($this->getJson(self::API.'/panel/ally/today?allyId=abc'), 422, 'validation_failed');

        // Una cuenta con rol de aliado pero sin perfil.
        DB::table('users')->where('id', $this->world->dinerId)->update(['role' => 'ally']);
        $this->assertApiError($this->actingAsWorld('diner')->getJson(self::API.'/panel/ally/today'), 404, 'not_found');
    }

    public function test_el_resumen_dice_de_quien_es_el_panel_para_la_vista_de_solo_lectura_del_administrador(): void
    {
        $publishedAt = DB::table('ally_profiles')->where('id', $this->world->allyId)->value('published_at');
        $expected = [
            'allyId' => $this->world->allyId,
            'displayName' => 'Mariana Ortega',
            'type' => 'chef',
            'status' => 'approved',
            'published' => $publishedAt !== null,
            'publishedAt' => Json::date(Sql::toDate($publishedAt)),
        ];

        $this->actingAsWorld('admin')->getJson(self::API.'/panel/ally/summary?allyId='.$this->world->allyId)
            ->assertOk()->assertExactJson(['data' => $expected]);
        // El aliado obtiene el suyo sin `allyId` (y con el suyo propio).
        $this->actingAsWorld('ally')->getJson(self::API.'/panel/ally/summary')->assertOk()->assertExactJson(['data' => $expected]);

        // Un aliado oculto por el equipo sigue teniendo panel (solo lectura para el administrador).
        DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->update(['status' => 'hidden']);
        $this->actingAsWorld('admin')->getJson(self::API.'/panel/ally/summary?allyId='.strtoupper($this->world->otherAllyId))
            ->assertOk()
            ->assertJsonPath('data.allyId', $this->world->otherAllyId)
            ->assertJsonPath('data.displayName', 'Diego Salazar')
            ->assertJsonPath('data.status', 'hidden');
    }

    public function test_hoy_muestra_lo_urgente_y_las_tareas_de_la_lista_de_verificacion(): void
    {
        $pending = $this->requestBooking(self::localAt(10))->unwrap();
        $accepted = $this->requestBooking(self::localAt(11))->unwrap();
        $this->service(AcceptBookingRequest::class)->execute(new AcceptBookingRequestInput($accepted['bookingId'], $this->world->actors['ally']))->unwrap();
        $upcoming = $this->submitAcceptAndPay(self::localAt(12));
        $this->submitAcceptAndPay(self::localAt(40));
        $row = DB::table('bookings')->where('id', $pending['bookingId'])->first();
        $this->assertNotNull($row);

        $today = $this->actingAsWorld('ally')->getJson(self::API.'/panel/ally/today')->assertOk();
        $today->assertJsonPath('data.allyId', $this->world->allyId)
            ->assertJsonPath('data.displayName', 'Mariana Ortega')
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.published', true);
        $this->assertSame([$pending['folio']], array_column((array) $today->json('data.pending'), 'folio'));
        $this->assertSame([$accepted['folio']], array_column((array) $today->json('data.awaitingPayment'), 'folio'));
        $this->assertSame([$upcoming['folio']], array_column((array) $today->json('data.upcoming'), 'folio'));
        $this->assertNotNull($today->json('data.awaitingPayment.0.paymentDeadline'));

        $this->assertSame([
            'bookingId' => $pending['bookingId'],
            'folio' => $pending['folio'],
            'status' => 'requested',
            'startsAt' => Json::date(self::localAt(10)),
            'endsAt' => Json::date(MexicoTime::addMinutes(self::localAt(10), 180)),
            'guests' => 6,
            'packageName' => ['es' => 'Paquete VIP', 'en' => 'VIP Package'],
            'dinerName' => 'Valeria Moreno',
            'zoneName' => (string) DB::table('zones')->where('id', $this->world->zoneId)->value('name'),
            'address' => 'Calle del Mar 12, Sayulita',
            'total' => 780_000,
            'allyPayout' => 639_600,
            'dietaryRestrictions' => null,
            'acceptanceDeadline' => Json::date(new \DateTimeImmutable((string) $row->acceptance_deadline.'Z')),
            'paymentDeadline' => null,
            // F5 (docs/API-F5-OPERACION.md): detalle antes de aceptar, alergias y check-in.
            'dinerLocale' => 'es',
            'notes' => null,
            'dishes' => [
                ['courseName' => ['es' => 'Plato fuerte', 'en' => 'Main'], 'dishName' => ['es' => 'Pescado zarandeado', 'en' => 'Pescado zarandeado']],
                ['courseName' => ['es' => 'Postre', 'en' => 'Dessert'], 'dishName' => ['es' => 'Pay de limón', 'en' => 'Pay de limón']],
            ],
            'allergens' => [],
            'allergySeverity' => 'none',
            'allergiesConfirmedAt' => null,
            'attendanceConfirmedAt' => null,
            'onTheWayAt' => null,
            'startedAt' => null,
            'finishedAt' => null,
            'rejectionReason' => null,
        ], $today->json('data.pending.0'));

        $this->assertEqualsCanonicalizing(
            [['key' => 'bio_too_short'], ['key' => 'missing_gallery_photos'], ['key' => 'package_count_out_of_range'], ['key' => 'no_payout_account']],
            (array) $today->json('data.tasks'),
        );

        // Oculto por el equipo: la tarea `hidden`.
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['status' => 'hidden']);
        $this->assertContains(['key' => 'hidden'], (array) $this->getJson(self::API.'/panel/ally/today')->assertOk()->json('data.tasks'));
    }

    public function test_el_calendario_junta_reservas_horario_y_fechas_bloqueadas_del_rango(): void
    {
        $a = $this->requestBooking(self::localAt(10))->unwrap();
        $b = $this->submitAcceptAndPay(self::localAt(40));
        DB::table('availability_blocks')->insert([
            ['ally_id' => $this->world->allyId, 'blocked_on' => '2027-01-15', 'reason' => null],
            ['ally_id' => $this->world->allyId, 'blocked_on' => '2027-03-15', 'reason' => null],
        ]);

        $calendar = $this->actingAsWorld('ally')->getJson(self::API.'/panel/ally/calendar?from=2027-01-01&to=2027-02-28')->assertOk();
        $calendar->assertJsonPath('data.timezone', 'America/Mexico_City')
            ->assertJsonPath('data.blockedDates', ['2027-01-15'])
            ->assertJsonPath('data.events.0', [
                'bookingId' => $a['bookingId'], 'folio' => $a['folio'], 'status' => 'requested',
                'startsAt' => Json::date(self::localAt(10)), 'endsAt' => Json::date(MexicoTime::addMinutes(self::localAt(10), 180)),
                'guests' => 6, 'packageName' => ['es' => 'Paquete VIP', 'en' => 'VIP Package'], 'dinerName' => 'Valeria Moreno',
                'zoneName' => (string) DB::table('zones')->where('id', $this->world->zoneId)->value('name'),
            ]);
        $this->assertSame([$a['folio'], $b['folio']], array_column((array) $calendar->json('data.events'), 'folio'));
        $this->assertCount(7, (array) $calendar->json('data.windows'));
        $calendar->assertJsonPath('data.windows.0', ['isoWeekday' => 1, 'start' => '10:00', 'end' => '24:00']);

        $this->assertSame([], $this->getJson(self::API.'/panel/ally/calendar?from=2027-01-01&to=2027-01-15')->assertOk()->json('data.events'));
        $this->assertApiError($this->getJson(self::API.'/panel/ally/calendar?from=2027-01-01&to=2027-05-01'), 422, 'validation_failed');
        $this->assertApiError($this->getJson(self::API.'/panel/ally/calendar?from=2027-01-01'), 422, 'validation_failed');
        $this->assertApiError($this->getJson(self::API.'/panel/ally/calendar'), 422, 'validation_failed');
    }

    public function test_el_estado_de_cuenta_sigue_cada_pago_hasta_la_liquidacion(): void
    {
        $paid = $this->paidBooking(self::localAt(30));
        $due = $this->paidBooking(self::localAt(31));
        $review = $this->paidBooking(self::localAt(32));
        $waiting = $this->paidBooking(self::localAt(33));
        $scheduled = $this->paidBooking(self::localAt(45));

        foreach ([$paid, $due] as $booking) {
            $this->clock->set(MexicoTime::addMinutes($booking['endsAt'], 1));
            $this->completeFinishedBookings();
        }
        $this->clock->set(MexicoTime::addMinutes($review['endsAt'], 10));
        $this->completeFinishedBookings();
        $this->service(OpenClaim::class)->execute(new OpenClaimInput(
            $review['bookingId'], $this->world->actors['diner'], ClaimType::Noncompliance, 'No llegó el postre.', [],
        ))->unwrap();
        $this->clock->set(MexicoTime::addMinutes($waiting['endsAt'], 1));
        $this->completeFinishedBookings();
        $this->clock->set(MexicoTime::addHours($waiting['endsAt'], 2));
        $this->service(RegisterPayout::class)->execute(new RegisterPayoutInput(
            $this->world->allyId, [$paid['bookingId']], 'SPEI-9', $this->world->actors['admin'],
        ))->unwrap();

        $earnings = $this->actingAsWorld('ally')->getJson(self::API.'/panel/ally/earnings')->assertOk();
        $earnings->assertJsonPath('data.payoutDelayHours', 48);
        $this->assertSame(
            [[$scheduled['folio'], 'scheduled'], [$waiting['folio'], 'waiting'], [$review['folio'], 'in_review'], [$due['folio'], 'due'], [$paid['folio'], 'paid']],
            array_map(static fn (array $item): array => [$item['folio'], $item['payoutStatus']], (array) $earnings->json('data.items')),
        );
        $earnings->assertJsonPath('data.items.0.estimatedPayoutAt', Json::date(MexicoTime::addHours($scheduled['endsAt'], 48)));
        $earnings->assertJsonPath('data.items.4.estimatedPayoutAt', null);
        $earnings->assertJsonPath('data.items.4.payoutId', (string) DB::table('payouts')->value('id'));
        $earnings->assertJsonPath('data.items.4.paidAt', Json::date($this->clock->now()));
        $earnings->assertJsonPath('data.items.3.paidAt', null);
        $earnings->assertJsonPath('data.summary', [
            'gross' => 5 * 780_000,
            'commission' => 5 * 140_400,
            'allyPayout' => 5 * 639_600,
            'pendingCharges' => 0,
            'paid' => 639_600,
            'pending' => 4 * 639_600,
            'nextPayoutAt' => Json::date(MexicoTime::addHours($due['endsAt'], 48)),
        ]);
        $earnings->assertJsonPath('data.charges', []);
        $earnings->assertJsonPath('data.payouts.0.folios', [$paid['folio']]);
        $earnings->assertJsonPath('data.payouts.0.transferReference', 'SPEI-9');

        // Acotado por fecha del servicio.
        $this->assertSame([$due['folio']], array_column((array) $this->getJson(self::API.'/panel/ally/earnings?from=2027-02-10&to=2027-02-10')->json('data.items'), 'folio'));

        $csv = $this->get(self::API.'/panel/ally/earnings/export')->assertOk();
        $csv->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $this->assertMatchesRegularExpression('/^attachment; filename="chefconnect-earnings-\d{8}\.csv"$/', (string) $csv->headers->get('Content-Disposition'));
        $content = (string) $csv->getContent();
        $this->assertStringStartsWith(self::BOM.'folio,fecha_servicio,paquete,invitados,total_mxn,comision_mxn,neto_mxn,estado_pago,fecha_estimada_pago,fecha_pago', $content);
        $this->assertStringContainsString("{$paid['folio']},2027-02-09 19:00,Paquete VIP,6,7800.00,1404.00,6396.00,paid,,", $content);
    }

    public function test_las_cargas_por_cancelar_del_aliado_quedan_en_su_estado_de_cuenta(): void
    {
        $booking = $this->paidBooking(self::localAt(30));
        $this->cancelBooking($booking['bookingId'], $this->world->actors['ally']);
        $charge = (int) DB::table('refunds')->where('booking_id', $booking['bookingId'])->value('ally_charge_cents');

        $earnings = $this->actingAsWorld('ally')->getJson(self::API.'/panel/ally/earnings')->assertOk();
        $earnings->assertJsonPath('data.items', []);
        if ($charge > 0) {
            $earnings->assertJsonPath('data.charges.0.folio', $booking['folio'])
                ->assertJsonPath('data.charges.0.amount', $charge)
                ->assertJsonPath('data.charges.0.settled', false)
                ->assertJsonPath('data.summary.pendingCharges', $charge);
        } else {
            $earnings->assertJsonPath('data.charges', []);
        }
    }

    public function test_las_estadisticas_miden_aceptacion_respuesta_y_motivos_de_rechazo(): void
    {
        $accepted = $this->requestBooking(self::localAt(10))->unwrap();
        $unavailable = $this->requestBooking(self::localAt(11))->unwrap();
        $menu = $this->requestBooking(self::localAt(12))->unwrap();

        $this->clock->advanceHours(0.5);
        $this->service(AcceptBookingRequest::class)->execute(new AcceptBookingRequestInput($accepted['bookingId'], $this->world->actors['ally']))->unwrap();
        $this->clock->advanceHours(1);
        $this->service(RejectBookingRequest::class)->execute(new RejectBookingRequestInput($unavailable['bookingId'], $this->world->actors['ally'], 'unavailable: tengo otro evento'))->unwrap();
        $this->service(RejectBookingRequest::class)->execute(new RejectBookingRequestInput($menu['bookingId'], $this->world->actors['ally'], 'No hago ese menú'))->unwrap();

        $this->actingAsWorld('ally')->getJson(self::API.'/panel/ally/stats?from=2027-01-01&to=2027-01-31')
            ->assertOk()
            ->assertExactJson(['data' => [
                'range' => ['from' => '2027-01-01', 'to' => '2027-01-31'],
                'requests' => 3,
                'accepted' => 1,
                'rejected' => 2,
                'expired' => 0,
                'completed' => 0,
                'cancelledByAlly' => 0,
                'cancelledByDiner' => 0,
                'acceptanceRate' => 0.3333,
                // (30 + 90 + 90) / 3
                'avgResponseMinutes' => 70.0,
                'rating' => ['average' => null, 'count' => 0],
                'earnings' => 0,
                'benchmark' => ['acceptanceRate' => null, 'avgResponseMinutes' => null, 'averageRating' => null],
                'rejectionReasons' => [['reason' => 'unavailable', 'count' => 1], ['reason' => 'other', 'count' => 1]],
            ]]);

        // Por omisión, los últimos 90 días locales.
        $this->getJson(self::API.'/panel/ally/stats')->assertOk()->assertJsonPath('data.range', ['from' => '2026-10-13', 'to' => '2027-01-10']);

        // Diego, del mismo tipo, se compara contra Mariana.
        $this->actingAsWorld('otherAlly')->getJson(self::API.'/panel/ally/stats?from=2027-01-01&to=2027-01-31')
            ->assertOk()
            ->assertJsonPath('data.requests', 0)
            ->assertJsonPath('data.benchmark', ['acceptanceRate' => 0.3333, 'avgResponseMinutes' => 70, 'averageRating' => null]);
    }

    public function test_las_resenas_abrevian_al_autor_y_el_resumen_cuenta_solo_las_visibles(): void
    {
        $first = $this->paidBooking(self::localAt(30));
        $second = $this->paidBooking(self::localAt(31));
        $this->clock->set(MexicoTime::addMinutes($first['endsAt'], 1));
        $this->completeFinishedBookings();
        $this->service(SubmitReview::class)->execute(new SubmitReviewInput($first['bookingId'], $this->world->actors['diner'], 5, 'Excelente'))->unwrap();
        $this->clock->set(MexicoTime::addMinutes($second['endsAt'], 1));
        $this->completeFinishedBookings();
        $this->service(SubmitReview::class)->execute(new SubmitReviewInput($second['bookingId'], $this->world->actors['diner'], 3, 'Regular'))->unwrap();
        $hidden = (string) DB::table('reviews')->where('booking_id', $second['bookingId'])->value('id');
        $this->service(ModerateReview::class)->execute(new ModerateReviewInput($hidden, false, $this->world->actors['admin']))->unwrap();

        $reviews = $this->actingAsWorld('ally')->getJson(self::API.'/panel/ally/reviews')->assertOk();
        $reviews->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.page', 1)
            ->assertJsonPath('data.perPage', 25)
            ->assertJsonPath('data.items.0', [
                'id' => $hidden, 'folio' => $second['folio'], 'reviewerName' => 'Valeria M.', 'rating' => 3, 'comment' => 'Regular',
                'visible' => false, 'createdAt' => Json::date($this->clock->now()),
            ])
            ->assertJsonPath('data.items.1.rating', 5)
            ->assertJsonPath('data.summary', ['average' => 5, 'count' => 1, 'distribution' => ['1' => 0, '2' => 0, '3' => 0, '4' => 0, '5' => 1]]);

        $this->assertSame([3], array_column((array) $this->getJson(self::API.'/panel/ally/reviews?rating=3')->json('data.items'), 'rating'));
        $this->assertSame(1, count((array) $this->getJson(self::API.'/panel/ally/reviews?perPage=1&page=2')->json('data.items')));
        $this->assertApiError($this->getJson(self::API.'/panel/ally/reviews?rating=6'), 422, 'validation_failed');
    }
}
