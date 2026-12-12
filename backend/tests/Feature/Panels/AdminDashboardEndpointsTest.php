<?php

declare(strict_types=1);

namespace Tests\Feature\Panels;

use App\Domain\Shared\MexicoTime;
use App\Http\Presenters\Json;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use Tests\Support\Time;

/** Tablero, series, cola de trabajo y línea de tiempo del administrador. */
final class AdminDashboardEndpointsTest extends AdminPanelTestCase
{
    /** Todas las lecturas del administrador (con parámetros válidos). */
    private const READS = [
        '/panel/admin/overview',
        '/panel/admin/timeseries?metric=requests',
        '/panel/admin/queue',
        '/panel/admin/bookings',
        '/panel/admin/allies',
        '/panel/admin/users',
        '/panel/admin/refunds',
        '/panel/admin/payouts',
        '/panel/admin/claims',
        '/panel/admin/reviews',
        '/panel/admin/audit',
        '/panel/admin/bookings/export',
        '/panel/admin/audit/export',
    ];

    public function test_las_lecturas_del_administrador_exigen_sesion_y_rol_de_administrador(): void
    {
        foreach (self::READS as $path) {
            $this->assertApiError($this->asGuest()->getJson(self::API.$path), 401, 'unauthenticated');
            foreach (['diner', 'ally'] as $who) {
                $this->assertApiError($this->actingAsWorld($who)->getJson(self::API.$path), 403, 'forbidden');
            }
            $this->actingAsWorld('admin')->get(self::API.$path)->assertOk();
        }
        $this->assertApiError($this->actingAsWorld('ally')->getJson(self::API.'/panel/admin/bookings/CCMX-NOPE/timeline'), 403, 'forbidden');
    }

    public function test_el_tablero_calcula_el_embudo_el_dinero_y_las_tasas_del_periodo_y_del_anterior(): void
    {
        $this->seedPanel();
        $refund = (int) DB::table('refunds')->sum('amount_cents');

        $response = $this->actingAsWorld('admin')->getJson(self::API.'/panel/admin/overview?from=2027-01-01&to=2027-02-28')->assertOk();

        $response->assertExactJson(['data' => [
            'range' => ['from' => '2027-01-01', 'to' => '2027-02-28'],
            'previousRange' => ['from' => '2026-11-03', 'to' => '2026-12-31'],
            'current' => [
                'requests' => 3,
                'accepted' => 3,
                'paid' => 3,
                'completed' => 2,
                'gmv' => 3 * self::TOTAL,
                // La de B no cuenta: terminó cancelada.
                'commission' => 2 * self::COMMISSION,
                'acceptanceRate' => 1.0,
                'avgResponseMinutes' => 0.0,
                'expired' => 0,
                'cancelled' => 1,
                'claims' => 1,
                'claimsPer100' => 50.0,
                'refundsCount' => 1,
                'refundsAmount' => $refund,
                'averageRating' => 5.0,
                'reviews' => 1,
            ],
            'previous' => [
                'requests' => 0, 'accepted' => 0, 'paid' => 0, 'completed' => 0, 'gmv' => 0, 'commission' => 0, 'acceptanceRate' => null,
                'avgResponseMinutes' => null, 'expired' => 0, 'cancelled' => 0, 'claims' => 0, 'claimsPer100' => null, 'refundsCount' => 0,
                'refundsAmount' => 0, 'averageRating' => null, 'reviews' => 0,
            ],
            'byZone' => [[
                'zoneId' => $this->world->zoneId, 'zoneSlug' => 'sayulita', 'zoneName' => (string) DB::table('zones')->where('id', $this->world->zoneId)->value('name'),
                'requests' => 3, 'paid' => 3, 'gmv' => 3 * self::TOTAL,
            ]],
            'byAllyType' => [['type' => 'chef', 'requests' => 3, 'paid' => 3, 'gmv' => 3 * self::TOTAL]],
            'supply' => ['approvedAllies' => 2, 'publishedAllies' => 2, 'pendingApplications' => 1],
        ]]);
        $this->assertGreaterThan(0, $refund);
    }

    public function test_el_tablero_usa_por_omision_los_ultimos_30_dias_locales_y_valida_el_periodo(): void
    {
        $this->actingAsWorld('admin')->getJson(self::API.'/panel/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.range', ['from' => '2026-12-12', 'to' => '2027-01-10'])
            ->assertJsonPath('data.previousRange', ['from' => '2026-11-12', 'to' => '2026-12-11']);

        $this->assertApiError($this->getJson(self::API.'/panel/admin/overview?from=2027-01-10&to=2027-01-01'), 422, 'validation_failed');
        $this->assertApiError($this->getJson(self::API.'/panel/admin/overview?from=2025-01-01&to=2027-01-10'), 422, 'validation_failed');
        $this->assertApiError($this->getJson(self::API.'/panel/admin/overview?from=2027-02-31'), 422, 'validation_failed');
    }

    public function test_la_serie_agrupa_en_fechas_locales_y_rellena_con_ceros(): void
    {
        // 2027-01-11 03:00 UTC es todavía el 10 de enero (21:00) en México: cuenta en el día local 2027-01-10.
        $this->clock->set(new DateTimeImmutable('2027-01-11T03:00:00Z', new DateTimeZone('UTC')));
        $this->requestBooking(self::localAt(20))->unwrap();

        $this->actingAsWorld('admin')->getJson(self::API.'/panel/admin/timeseries?metric=requests&granularity=day&from=2027-01-09&to=2027-01-11')
            ->assertOk()
            ->assertExactJson(['data' => [
                'metric' => 'requests', 'granularity' => 'day', 'from' => '2027-01-09', 'to' => '2027-01-11',
                'points' => [['bucket' => '2027-01-09', 'value' => 0], ['bucket' => '2027-01-10', 'value' => 1], ['bucket' => '2027-01-11', 'value' => 0]],
            ]]);
    }

    public function test_la_serie_semanal_empieza_en_lunes_y_la_mensual_suma_centavos(): void
    {
        $this->seedPanel();

        $this->actingAsWorld('admin')->getJson(self::API.'/panel/admin/timeseries?metric=requests&granularity=week&from=2027-01-01&to=2027-01-31')
            ->assertOk()
            ->assertJsonPath('data.points', [
                ['bucket' => '2026-12-28', 'value' => 0],
                ['bucket' => '2027-01-04', 'value' => 3],
                ['bucket' => '2027-01-11', 'value' => 0],
                ['bucket' => '2027-01-18', 'value' => 0],
                ['bucket' => '2027-01-25', 'value' => 0],
            ]);

        $this->getJson(self::API.'/panel/admin/timeseries?metric=gmv&granularity=month&from=2027-01-01&to=2027-03-31')
            ->assertOk()
            ->assertJsonPath('data.points', [
                ['bucket' => '2027-01-01', 'value' => 3 * self::TOTAL],
                ['bucket' => '2027-02-01', 'value' => 0],
                ['bucket' => '2027-03-01', 'value' => 0],
            ]);

        $this->getJson(self::API.'/panel/admin/timeseries?metric=commission&granularity=month&from=2027-01-01&to=2027-01-31')
            ->assertOk()
            ->assertJsonPath('data.points', [['bucket' => '2027-01-01', 'value' => 2 * self::COMMISSION]]);

        $this->getJson(self::API.'/panel/admin/timeseries?metric=claims&granularity=month&from=2027-01-01&to=2027-02-28')
            ->assertOk()
            ->assertJsonPath('data.points', [['bucket' => '2027-01-01', 'value' => 0], ['bucket' => '2027-02-01', 'value' => 1]]);
    }

    public function test_la_serie_rechaza_metricas_desconocidas_y_demasiados_puntos(): void
    {
        $this->actingAsWorld('admin');
        $this->assertApiError($this->getJson(self::API.'/panel/admin/timeseries?metric=visits'), 422, 'validation_failed');
        $this->assertApiError($this->getJson(self::API.'/panel/admin/timeseries'), 422, 'validation_failed');
        $this->assertApiError($this->getJson(self::API.'/panel/admin/timeseries?metric=paid&granularity=hour'), 422, 'validation_failed');
        $this->assertApiError($this->getJson(self::API.'/panel/admin/timeseries?metric=paid&granularity=day&from=2025-12-01&to=2027-01-31'), 422, 'validation_failed');
        $this->getJson(self::API.'/panel/admin/timeseries?metric=paid&granularity=week&from=2026-01-01&to=2027-01-31')->assertOk();
    }

    public function test_la_cola_ordena_los_vencidos_primero_y_calcula_antiguedad_y_sla(): void
    {
        ['allyId' => $allyId, 'a' => $a, 'b' => $b, 'c' => $c, 'claimId' => $claimId] = $this->seedPanel();
        $refundId = (string) DB::table('refunds')->where('booking_id', $b['bookingId'])->value('id');
        $refundAmount = (int) DB::table('refunds')->where('id', $refundId)->value('amount_cents');
        $now = $this->clock->now();
        $created = Time::now();
        $dueSince = MexicoTime::addHours($a['endsAt'], 48);
        $claimSince = MexicoTime::addMinutes($c['endsAt'], 10);

        $this->actingAsWorld('admin')->getJson(self::API.'/panel/admin/queue')
            ->assertOk()
            ->assertExactJson(['data' => [
                'items' => [
                    [
                        'kind' => 'ally_application', 'id' => $allyId, 'reference' => 'Thomas Reed Cocteles', 'title' => 'mixologist',
                        'detail' => 'Thomas Reed · thomas.reed@example.test', 'amount' => null, 'since' => Json::date($created),
                        'ageHours' => round(MexicoTime::hoursBetween($created, $now), 1), 'slaHours' => 72, 'overdue' => true,
                        'startsAt' => null,
                    ],
                    [
                        'kind' => 'refund', 'id' => $refundId, 'reference' => $b['folio'],
                        'title' => (string) DB::table('refunds')->where('id', $refundId)->value('reason'), 'detail' => 'Valeria Moreno',
                        'amount' => $refundAmount, 'since' => Json::date($created),
                        'ageHours' => round(MexicoTime::hoursBetween($created, $now), 1), 'slaHours' => 48, 'overdue' => true,
                        'startsAt' => null,
                    ],
                    [
                        'kind' => 'payout', 'id' => $this->world->allyId, 'reference' => 'Mariana Ortega', 'title' => 'Mariana Ortega',
                        'detail' => $a['folio'], 'amount' => self::ALLY_PAYOUT, 'since' => Json::date($dueSince),
                        'ageHours' => 1.0, 'slaHours' => 24, 'overdue' => false, 'startsAt' => null,
                    ],
                    [
                        'kind' => 'claim', 'id' => $claimId, 'reference' => $c['folio'], 'title' => 'noncompliance',
                        'detail' => 'La cena terminó antes de lo acordado.', 'amount' => null, 'since' => Json::date($claimSince),
                        'ageHours' => round(MexicoTime::hoursBetween($claimSince, $now), 1), 'slaHours' => 24, 'overdue' => false,
                        'startsAt' => null,
                    ],
                ],
                'counts' => ['ally_application' => 1, 'claim' => 1, 'payment_anomaly' => 0, 'refund' => 1, 'payout' => 1, 'attendance_unconfirmed' => 0],
            ]]);
    }

    public function test_la_linea_de_tiempo_junta_fechas_pagos_reembolso_reclamacion_resena_y_bitacora(): void
    {
        ['a' => $a, 'b' => $b, 'c' => $c] = $this->seedPanel();
        $this->actingAsWorld('admin');

        $timeline = $this->getJson(self::API."/panel/admin/bookings/{$a['folio']}/timeline")->assertOk();
        $timeline->assertJsonPath('data.booking', ['id' => $a['bookingId'], 'folio' => $a['folio'], 'status' => 'completed']);
        $this->assertSame(
            ['booking.requested', 'booking.accepted', 'booking.paid', 'payment', 'booking.completed', 'review'],
            array_column((array) $timeline->json('data.events'), 'kind'),
        );
        $timeline->assertJsonPath('data.events.0.actor', ['id' => $this->world->dinerId, 'fullName' => 'Valeria Moreno', 'role' => 'diner']);
        $timeline->assertJsonPath('data.events.0.detail', ['guests' => 6, 'total' => self::TOTAL]);
        $timeline->assertJsonPath('data.events.1.actor.id', $this->world->allyUserId);
        $timeline->assertJsonPath('data.events.3.detail.amount', self::TOTAL);
        $timeline->assertJsonPath('data.events.5.detail.rating', 5);

        // Por UUID también; la cancelada trae el reembolso.
        $cancelled = $this->getJson(self::API."/panel/admin/bookings/{$b['bookingId']}/timeline")->assertOk();
        $kinds = array_column((array) $cancelled->json('data.events'), 'kind');
        $this->assertSame(['booking.requested', 'booking.accepted', 'booking.paid', 'booking.cancelled', 'payment', 'refund.created'], $kinds);
        $cancelled->assertJsonPath('data.events.3.detail', ['cancelledBy' => 'diner']);
        $cancelled->assertJsonPath('data.events.5.detail.status', 'pending');

        // La reclamación trae su entrada de la bitácora (`claim.open` sobre la reserva), con quién la hizo.
        $claimed = $this->getJson(self::API."/panel/admin/bookings/{$c['folio']}/timeline")->assertOk();
        $this->assertSame(
            ['booking.requested', 'booking.accepted', 'booking.paid', 'payment', 'booking.completed', 'claim.opened', 'audit'],
            array_column((array) $claimed->json('data.events'), 'kind'),
        );
        $claimed->assertJsonPath('data.events.5.detail.type', 'noncompliance');
        $claimed->assertJsonPath('data.events.6.detail.action', 'claim.open');
        $claimed->assertJsonPath('data.events.6.actor.id', $this->world->dinerId);

        $this->assertApiError($this->getJson(self::API.'/panel/admin/bookings/CCMX-NOEXISTE/timeline'), 404, 'not_found');
    }
}
