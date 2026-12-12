<?php

declare(strict_types=1);

namespace Tests\Feature\Panels;

use App\Application\UseCases\Money\RegisterPayout;
use App\Application\UseCases\Money\RegisterPayoutInput;
use App\Http\Presenters\Json;
use Illuminate\Support\Facades\DB;
use Tests\Support\Time;

/** Tablas paginadas del administrador: forma JSON, filtros, búsqueda, orden, paginación y exportación CSV. */
final class AdminTablesEndpointsTest extends AdminPanelTestCase
{
    private const BOM = "\xEF\xBB\xBF";

    /**
     * @param  array<string, mixed>  $json
     * @return list<string>
     */
    private static function column(array $json, string $key): array
    {
        return array_map(static fn (array $item): string => (string) data_get($item, $key), $json['data']['items']);
    }

    /** @return array<string, mixed> */
    private function table(string $path): array
    {
        return (array) $this->getJson(self::API.$path)->assertOk()->json();
    }

    public function test_la_tabla_de_reservas_entrega_cada_fila_con_su_forma_exacta(): void
    {
        ['a' => $a] = $this->seedPanel();
        $booking = DB::table('bookings')->where('id', $a['bookingId'])->first();
        $this->assertNotNull($booking);
        $zoneName = (string) DB::table('zones')->where('id', $this->world->zoneId)->value('name');

        $this->actingAsWorld('admin')->getJson(self::API."/panel/admin/bookings?q={$a['folio']}")
            ->assertOk()
            ->assertExactJson(['data' => [
                'items' => [[
                    'id' => $a['bookingId'],
                    'folio' => $a['folio'],
                    'status' => 'completed',
                    'createdAt' => Json::date(Time::now()),
                    'startsAt' => Json::date(self::localAt(30)),
                    'endsAt' => Json::date($a['endsAt']),
                    'guests' => 6,
                    'total' => self::TOTAL,
                    'commission' => self::COMMISSION,
                    'allyPayout' => self::ALLY_PAYOUT,
                    'acceptanceDeadline' => Json::date(new \DateTimeImmutable((string) $booking->acceptance_deadline.'Z')),
                    'paymentDeadline' => Json::date(new \DateTimeImmutable((string) $booking->payment_deadline.'Z')),
                    'paidAt' => Json::date(Time::now()),
                    'cancelledAt' => null,
                    'cancelledBy' => null,
                    'diner' => ['id' => $this->world->dinerId, 'fullName' => 'Valeria Moreno', 'email' => 'valeria.moreno@example.test'],
                    'ally' => ['id' => $this->world->allyId, 'displayName' => 'Mariana Ortega', 'slug' => 'mariana-ortega', 'type' => 'chef'],
                    'package' => ['id' => $this->world->packageId, 'name' => ['es' => 'Paquete VIP', 'en' => 'VIP Package']],
                    'zone' => ['id' => $this->world->zoneId, 'slug' => 'sayulita', 'name' => $zoneName],
                    'hasOpenClaim' => false,
                    'hasReview' => true,
                ]],
                'total' => 1,
                'page' => 1,
                'perPage' => 25,
            ]]);
    }

    public function test_la_tabla_de_reservas_filtra_busca_ordena_y_pagina(): void
    {
        ['a' => $a, 'b' => $b, 'c' => $c] = $this->seedPanel();
        $this->actingAsWorld('admin');

        $this->assertSame([$a['folio'], $b['folio'], $c['folio']], self::column($this->table('/panel/admin/bookings?sort=startsAt&dir=asc'), 'folio'));
        $this->assertSame([$c['folio'], $b['folio'], $a['folio']], self::column($this->table('/panel/admin/bookings?sort=startsAt&dir=desc'), 'folio'));
        $this->assertSame([$a['folio'], $c['folio']], self::column($this->table('/panel/admin/bookings?status=completed&sort=startsAt&dir=asc'), 'folio'));
        $this->assertSame([$b['folio'], $c['folio']], self::column($this->table('/panel/admin/bookings?status=cancelled,completed&sort=startsAt&dir=asc&q=CCMX&from=2027-02-10&to=2027-02-28'), 'folio'));
        $this->assertSame([$c['folio']], self::column($this->table('/panel/admin/bookings?q=ortega&sort=startsAt&dir=desc&perPage=1'), 'folio'));
        $this->assertSame(3, $this->table('/panel/admin/bookings?q=VALERIA')['data']['total']);
        $this->assertSame(0, $this->table('/panel/admin/bookings?zone=bucerias')['data']['total']);
        $this->assertSame(3, $this->table('/panel/admin/bookings?zone=sayulita&allyType=chef&allyId='.$this->world->allyId.'&dinerId='.$this->world->dinerId)['data']['total']);
        $this->assertSame(3, $this->table('/panel/admin/bookings?dateField=createdAt&from=2027-01-10&to=2027-01-10')['data']['total']);
        $this->assertSame(0, $this->table('/panel/admin/bookings?from=2027-01-10&to=2027-01-10')['data']['total']);
        $this->assertSame([$c['folio']], self::column($this->table('/panel/admin/bookings?sort=startsAt&dir=asc&perPage=1&page=3'), 'folio'));

        $page = $this->table('/panel/admin/bookings?sort=startsAt&dir=asc&perPage=2&page=2');
        $this->assertSame(['total' => 3, 'page' => 2, 'perPage' => 2], ['total' => $page['data']['total'], 'page' => $page['data']['page'], 'perPage' => $page['data']['perPage']]);
        $this->assertSame([$c['folio']], self::column($page, 'folio'));

        // Valores fuera de lo permitido.
        foreach (['sort=name', 'status=sent', 'dir=up', 'perPage=101', 'page=0', 'allyType=baker', 'dateField=endsAt', 'from=2027-13-01', 'allyId=abc'] as $query) {
            $this->assertApiError($this->getJson(self::API."/panel/admin/bookings?{$query}"), 422, 'validation_failed');
        }
    }

    public function test_la_tabla_de_aliados_trae_su_desempeno_y_sus_zonas(): void
    {
        ['allyId' => $thomasAllyId] = $this->seedPanel();
        $this->actingAsWorld('admin');

        $all = $this->table('/panel/admin/allies');
        $this->assertSame(['Diego Salazar', 'Mariana Ortega', 'Thomas Reed Cocteles'], self::column($all, 'displayName'));
        $mariana = $all['data']['items'][1];
        $this->assertSame([
            'allyId' => $this->world->allyId, 'userId' => $this->world->allyUserId, 'displayName' => 'Mariana Ortega', 'slug' => 'mariana-ortega',
            'type' => 'chef', 'status' => 'approved', 'published' => true, 'email' => 'mariana.ortega@example.test', 'warnings' => 0,
            'zones' => [(string) DB::table('zones')->where('id', $this->world->zoneId)->value('name')], 'hasPayoutAccount' => false,
            'rating' => 5, 'reviews' => 1, 'requests' => 3, 'completed' => 2, 'acceptanceRate' => 1,
        ], array_intersect_key($mariana, array_flip(['allyId', 'userId', 'displayName', 'slug', 'type', 'status', 'published', 'email', 'warnings', 'zones', 'hasPayoutAccount', 'rating', 'reviews', 'requests', 'completed', 'acceptanceRate'])));
        foreach (['publishedAt', 'approvedAt', 'createdAt', 'phone'] as $key) {
            $this->assertArrayHasKey($key, $mariana);
        }

        $this->assertSame([$thomasAllyId], self::column($this->table('/panel/admin/allies?status=pending'), 'allyId'));
        $this->assertSame([$thomasAllyId], self::column($this->table('/panel/admin/allies?type=mixologist'), 'allyId'));
        $this->assertSame([$thomasAllyId], self::column($this->table('/panel/admin/allies?published=false'), 'allyId'));
        $this->assertSame(['Diego Salazar', 'Mariana Ortega'], self::column($this->table('/panel/admin/allies?published=true&status=approved&zone=sayulita'), 'displayName'));
        $this->assertSame(['Mariana Ortega'], self::column($this->table('/panel/admin/allies?q=mariana.ortega@'), 'displayName'));
        $this->assertSame(['Mariana Ortega', 'Diego Salazar', 'Thomas Reed Cocteles'], self::column($this->table('/panel/admin/allies?sort=completed&dir=desc'), 'displayName'));
        $this->assertApiError($this->getJson(self::API.'/panel/admin/allies?type=noncompliance'), 422, 'validation_failed');
    }

    public function test_la_tabla_de_usuarios_filtra_por_rol_y_busca_por_nombre_correo_o_telefono(): void
    {
        $this->seedPanel();
        $this->actingAsWorld('admin');

        $this->assertSame(
            ['Diego Salazar', 'Equipo ChefConnect', 'Mariana Ortega', 'Thomas Reed', 'Valeria Moreno'],
            self::column($this->table('/panel/admin/users?sort=name&dir=asc'), 'fullName'),
        );
        $this->assertSame(['Diego Salazar', 'Mariana Ortega'], self::column($this->table('/panel/admin/users?role=ally&sort=name&dir=asc'), 'fullName'));
        $this->assertSame(['Equipo ChefConnect', 'Thomas Reed', 'Valeria Moreno'], self::column($this->table('/panel/admin/users?role=admin,diner&sort=email&dir=asc&q=e'), 'fullName'));

        $valeria = $this->table('/panel/admin/users?q=valeria')['data']['items'];
        $this->assertSame([[
            'id' => $this->world->dinerId, 'fullName' => 'Valeria Moreno', 'email' => 'valeria.moreno@example.test', 'phone' => '+52 322 000 0000',
            'role' => 'diner', 'locale' => 'es', 'emailVerified' => true, 'createdAt' => Json::date(Time::now()), 'allyId' => null, 'bookings' => 3,
        ]], $valeria);
        $this->assertSame($this->world->allyId, $this->table('/panel/admin/users?q=mariana')['data']['items'][0]['allyId']);
        $this->assertApiError($this->getJson(self::API.'/panel/admin/users?role=owner'), 422, 'validation_failed');
    }

    public function test_reembolsos_liquidaciones_reclamaciones_y_resenas(): void
    {
        ['a' => $a, 'b' => $b, 'c' => $c, 'claimId' => $claimId] = $this->seedPanel();
        $this->service(RegisterPayout::class)->execute(new RegisterPayoutInput(
            $this->world->allyId, [$a['bookingId']], 'SPEI-123', $this->world->actors['admin'],
        ))->unwrap();
        $this->actingAsWorld('admin');

        $refunds = $this->table('/panel/admin/refunds?status=pending');
        $this->assertSame([$b['folio']], self::column($refunds, 'folio'));
        $this->assertEquals(['status' => 'pending', 'cancelledBy' => 'diner', 'dinerName' => 'Valeria Moreno', 'allyName' => 'Mariana Ortega', 'executedAt' => null, 'executedByName' => null],
            array_intersect_key($refunds['data']['items'][0], array_flip(['status', 'cancelledBy', 'dinerName', 'allyName', 'executedAt', 'executedByName'])));
        $this->assertSame(0, $this->table('/panel/admin/refunds?status=executed,failed')['data']['total']);

        $payouts = $this->table('/panel/admin/payouts?q=SPEI');
        $this->assertSame(1, $payouts['data']['total']);
        $this->assertSame([$a['folio']], $payouts['data']['items'][0]['folios']);
        $this->assertEquals(['allyId' => $this->world->allyId, 'allyName' => 'Mariana Ortega', 'amount' => self::ALLY_PAYOUT, 'transferReference' => 'SPEI-123', 'registeredByName' => 'Equipo ChefConnect'],
            array_intersect_key($payouts['data']['items'][0], array_flip(['allyId', 'allyName', 'amount', 'transferReference', 'registeredByName'])));
        $this->assertSame(1, $this->table("/panel/admin/payouts?q={$a['folio']}")['data']['total']);
        $this->assertSame(0, $this->table('/panel/admin/payouts?allyId='.$this->world->otherAllyId)['data']['total']);

        $claims = $this->table('/panel/admin/claims?status=open&type=noncompliance');
        $this->assertSame([$claimId], self::column($claims, 'id'));
        $this->assertEquals(['folio' => $c['folio'], 'openedByName' => 'Valeria Moreno', 'allyName' => 'Mariana Ortega', 'evidencePaths' => ['claims/foto-1.jpg'], 'resolvedAt' => null, 'resolvedByName' => null],
            array_intersect_key($claims['data']['items'][0], array_flip(['folio', 'openedByName', 'allyName', 'evidencePaths', 'resolvedAt', 'resolvedByName'])));
        $this->assertSame(0, $this->table('/panel/admin/claims?status=resolved')['data']['total']);
        $this->assertSame(1, $this->table('/panel/admin/claims?q=antes de lo acordado')['data']['total']);

        $reviews = $this->table('/panel/admin/reviews?rating=5&visible=true');
        $this->assertSame([['folio' => $a['folio'], 'allyName' => 'Mariana Ortega', 'reviewerName' => 'Valeria Moreno', 'rating' => 5, 'comment' => 'Excelente', 'visible' => true]],
            array_map(static fn (array $row): array => array_intersect_key($row, array_flip(['folio', 'allyName', 'reviewerName', 'rating', 'comment', 'visible'])), $reviews['data']['items']));
        $this->assertSame(0, $this->table('/panel/admin/reviews?visible=false')['data']['total']);
    }

    public function test_la_bitacora_filtra_por_accion_entidad_y_actor(): void
    {
        ['allyId' => $thomasAllyId, 'c' => $c] = $this->seedPanel();
        $this->actingAsWorld('admin');

        $all = $this->table('/panel/admin/audit');
        $this->assertSame(['claim.open', 'ally.apply'], self::column($all, 'action'));

        $claim = $this->table('/panel/admin/audit?action=claim.')['data']['items'];
        $this->assertCount(1, $claim);
        $this->assertSame('booking', $claim[0]['entity']);
        $this->assertSame($c['folio'], $claim[0]['entityId']);
        $this->assertSame(['id' => $this->world->dinerId, 'fullName' => 'Valeria Moreno', 'role' => 'diner'], $claim[0]['actor']);
        $this->assertSame('noncompliance', $claim[0]['detail']['type']);
        $this->assertIsInt($claim[0]['id']);

        $this->assertSame([$thomasAllyId], self::column($this->table('/panel/admin/audit?entity=ally&action=ally.apply'), 'entityId'));
        $this->assertSame(['ally.apply'], self::column($this->table('/panel/admin/audit?actorId='.$this->world->otherDinerId), 'action'));
        $this->assertSame(['claim.open'], self::column($this->table("/panel/admin/audit?q={$c['folio']}"), 'action'));
        $this->assertSame(0, $this->table('/panel/admin/audit?action=claim')['data']['total']);
        $this->assertSame(['ally.apply'], self::column($this->table('/panel/admin/audit?dir=asc&perPage=1'), 'action'));
    }

    public function test_exporta_cada_tabla_en_csv_con_bom_y_los_mismos_filtros(): void
    {
        ['a' => $a, 'c' => $c] = $this->seedPanel();
        $this->actingAsWorld('admin');

        $response = $this->get(self::API.'/panel/admin/bookings/export?status=completed&sort=startsAt&dir=asc', ['Accept' => 'application/json'])->assertOk();
        $response->assertHeader('Content-Type', 'text/csv; charset=utf-8');
        $response->assertHeader('Content-Disposition', 'attachment; filename="chefconnect-bookings-20270211.csv"');
        $content = (string) $response->getContent();
        $this->assertStringStartsWith(self::BOM.'folio,estado,creada,inicio,fin,invitados,total_mxn,comision_mxn,neto_aliado_mxn,', $content);
        $lines = explode("\r\n", trim(substr($content, strlen(self::BOM))));
        $this->assertCount(3, $lines);
        $this->assertStringStartsWith("{$a['folio']},completed,2027-01-10 12:00,2027-02-09 19:00,2027-02-09 22:00,6,7800.00,1404.00,6396.00,Valeria Moreno,", $lines[1]);
        $this->assertStringStartsWith("{$c['folio']},completed,", $lines[2]);

        foreach (['allies' => 'id,nombre,slug', 'users' => 'id,nombre,correo', 'refunds' => 'id,folio,comensal', 'payouts' => 'id,aliado,monto_mxn',
            'claims' => 'id,folio,tipo', 'reviews' => 'id,folio,aliado', 'audit' => 'id,fecha,actor'] as $table => $header) {
            $csv = (string) $this->get(self::API."/panel/admin/{$table}/export")->assertOk()->getContent();
            $this->assertStringStartsWith(self::BOM.$header, $csv, $table);
        }

        $this->assertApiError($this->actingAsWorld('ally')->getJson(self::API.'/panel/admin/users/export'), 403, 'forbidden');
    }
}
