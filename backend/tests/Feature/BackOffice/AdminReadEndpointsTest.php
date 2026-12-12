<?php

declare(strict_types=1);

namespace Tests\Feature\BackOffice;

use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Claims\OpenClaim;
use App\Application\UseCases\Claims\OpenClaimInput;
use App\Application\UseCases\Moderation\SubmitAllyApplication;
use App\Application\UseCases\Moderation\SubmitAllyApplicationInput;
use App\Application\UseCases\Money\RegisterPayout;
use App\Application\UseCases\Money\RegisterPayoutInput;
use App\Application\UseCases\Reviews\SubmitReview;
use App\Application\UseCases\Reviews\SubmitReviewInput;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\ClaimType;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;
use App\Http\Presenters\Json;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\Time;

/** Lecturas del panel de administración: forma JSON exacta, solo para el administrador y con sesión. */
final class AdminReadEndpointsTest extends BackOfficeApiTestCase
{
    /** Todas las lecturas del panel (salvo descargas, que tienen su propia prueba). */
    private const READS = [
        '/admin/counts',
        '/admin/applications',
        '/admin/allies',
        '/admin/refunds/pending',
        '/admin/payments/anomalies',
        '/admin/claims',
        '/admin/payouts/due',
        '/admin/payouts',
        '/admin/reviews',
    ];

    private const NOW = '2027-01-10T18:00:00.000Z';

    /**
     * Panel con algo de todo: una solicitud de alta pendiente (Thomas), una reserva concluida y reseñada cuyo pago al aliado ya
     * procede (A) y con un pago duplicado, una cancelada por la comensal con reembolso pendiente (B) y otra concluida con una
     * reclamación abierta (C). El reloj queda 49 horas después del servicio de A.
     *
     * @return array{allyId: string, a: array{bookingId: string, folio: string, endsAt: DateTimeImmutable}, b: array{bookingId: string, folio: string, endsAt: DateTimeImmutable}, c: array{bookingId: string, folio: string, endsAt: DateTimeImmutable}, claimId: string}
     */
    private function seedPanel(): array
    {
        $allyId = $this->service(SubmitAllyApplication::class)->execute(new SubmitAllyApplicationInput(
            actor: $this->world->actors['otherDiner'],
            type: AllyType::Mixologist,
            displayName: 'Thomas Reed Cocteles',
            yearsOfExperience: 5,
            languages: ['English', 'Español'],
            transport: 'Auto propio',
            certifications: null,
            curp: 'HEGG560427MVZRRL04',
            rfc: 'GODE561231GR8',
            files: array_combine(
                array_map(static fn (AllyDocumentType $t): string => $t->value, AllyDocumentType::cases()),
                array_map(static fn (AllyDocumentType $t): UploadedFile => new UploadedFile("{$t->value}.pdf", 'x', $t === AllyDocumentType::ProfessionalPhoto ? "\x89PNG\r\n\x1a\n" : '%PDF-1.4'), AllyDocumentType::cases()),
            ),
        ))->unwrap();

        $a = $this->paidBooking(self::localAt(30));
        $b = $this->paidBooking(self::localAt(31));
        $c = $this->paidBooking(self::localAt(32));
        $this->cancelBooking($b['bookingId'], $this->world->actors['diner']);
        $this->gateway->givenPayment(externalReference: $a['folio'], providerPaymentId: 'MP-DUP', amount: Money::pesos(7800));
        $this->processPayment('MP-DUP');

        $this->clock->set(MexicoTime::addMinutes($a['endsAt'], 1));
        $this->completeFinishedBookings();
        $this->service(SubmitReview::class)->execute(new SubmitReviewInput($a['bookingId'], $this->world->actors['diner'], 5, 'Excelente'))->unwrap();

        $this->clock->set(MexicoTime::addMinutes($c['endsAt'], 10));
        $claimId = $this->service(OpenClaim::class)->execute(new OpenClaimInput(
            $c['bookingId'],
            $this->world->actors['diner'],
            ClaimType::Noncompliance,
            'La cena terminó antes de lo acordado.',
            ['claims/foto-1.jpg'],
        ))->unwrap();

        $this->clock->set(MexicoTime::addHours($a['endsAt'], 49));
        $this->completeFinishedBookings();

        return ['allyId' => $allyId, 'a' => $a, 'b' => $b, 'c' => $c, 'claimId' => $claimId];
    }

    public function test_los_contadores_del_tablero_usan_el_reloj_y_el_plazo_de_la_api(): void
    {
        $this->seedPanel();

        $this->actingAsWorld('admin')->getJson(self::API.'/admin/counts')
            ->assertOk()
            ->assertExactJson(['data' => [
                'pendingApplications' => 1,
                'pendingRefunds' => 1,
                'openClaims' => 1,
                'paymentAnomalies' => 1,
                'duePayoutBookings' => 1,
            ]]);
    }

    public function test_lista_las_solicitudes_con_sus_documentos_y_curp_rfc_en_claro(): void
    {
        ['allyId' => $allyId] = $this->seedPanel();
        $documents = DB::table('ally_documents')->where('ally_id', $allyId)->orderBy('created_at')->orderBy('id')->get()
            ->map(static fn (object $d): array => ['id' => $d->id, 'type' => $d->type, 'fileName' => $d->file_name])->all();

        $expected = ['data' => [[
            'allyId' => $allyId,
            'displayName' => 'Thomas Reed Cocteles',
            'type' => 'mixologist',
            'status' => 'pending',
            'experienceYears' => 5,
            'languages' => ['English', 'Español'],
            'applicantName' => 'Thomas Reed',
            'applicantEmail' => 'thomas.reed@example.test',
            'applicantPhone' => '+52 322 000 0000',
            'curp' => 'HEGG560427MVZRRL04',
            'rfc' => 'GODE561231GR8',
            'reviewNote' => null,
            'createdAt' => self::NOW,
            'documents' => $documents,
        ]]];
        $this->assertCount(5, $documents);
        $this->actingAsWorld('admin')->getJson(self::API.'/admin/applications')->assertOk()->assertExactJson($expected);
        $this->actingAsWorld('admin')->getJson(self::API.'/admin/applications?status=pending,rejected')->assertOk()->assertExactJson($expected);
        $this->actingAsWorld('admin')->getJson(self::API.'/admin/applications?status=rejected')->assertOk()->assertExactJson(['data' => []]);
        $this->assertApiError($this->actingAsWorld('admin')->getJson(self::API.'/admin/applications?status=pending,borrado'), 422, 'validation_failed');
    }

    public function test_lista_los_aliados_por_nombre_con_sus_avisos_sin_las_solicitudes_pendientes(): void
    {
        $this->seedPanel();
        DB::table('ally_warnings')->insert([
            'id' => '00000000-0000-4000-c000-000000000001',
            'ally_id' => $this->world->otherAllyId,
            'reason' => 'Contrató por fuera',
            'registered_by' => $this->world->adminId,
            'created_at' => '2027-01-10 18:00:00.000',
        ]);

        $this->actingAsWorld('admin')->getJson(self::API.'/admin/allies')
            ->assertOk()
            ->assertExactJson(['data' => [
                ['allyId' => $this->world->otherAllyId, 'displayName' => 'Diego Salazar', 'slug' => 'diego-salazar', 'type' => 'chef', 'status' => 'approved', 'published' => true, 'email' => 'diego.salazar@example.test', 'warnings' => 1],
                ['allyId' => $this->world->allyId, 'displayName' => 'Mariana Ortega', 'slug' => 'mariana-ortega', 'type' => 'chef', 'status' => 'approved', 'published' => true, 'email' => 'mariana.ortega@example.test', 'warnings' => 0],
            ]]);
    }

    public function test_lista_reembolsos_pendientes_y_pagos_con_anomalia_con_dinero_en_centavos(): void
    {
        ['a' => $a, 'b' => $b] = $this->seedPanel();
        $refund = DB::table('refunds')->first();
        $duplicate = DB::table('payments')->where('provider_payment_id', 'MP-DUP')->first();
        $this->assertNotNull($refund);
        $this->assertNotNull($duplicate);

        $this->actingAsWorld('admin')->getJson(self::API.'/admin/refunds/pending')
            ->assertOk()
            ->assertExactJson(['data' => [[
                'id' => $refund->id,
                'bookingId' => $b['bookingId'],
                'folio' => $b['folio'],
                'dinerName' => 'Valeria Moreno',
                'amount' => 750_000,
                'allyCharge' => 0,
                'reason' => $refund->reason,
                'createdAt' => self::NOW,
            ]]]);
        $this->assertStringStartsWith('cancelled_by_diner:', $refund->reason);

        $this->actingAsWorld('admin')->getJson(self::API.'/admin/payments/anomalies')
            ->assertOk()
            ->assertExactJson(['data' => [[
                'paymentId' => $duplicate->id,
                'bookingId' => $a['bookingId'],
                'folio' => $a['folio'],
                'anomaly' => 'duplicate_payment',
                'providerPaymentId' => 'MP-DUP',
                'amount' => 780_000,
                'bookingTotal' => 780_000,
                'dinerName' => 'Valeria Moreno',
                'createdAt' => self::NOW,
            ]]]);
    }

    public function test_lista_reclamaciones_abiertas_o_resueltas(): void
    {
        ['c' => $c, 'claimId' => $claimId] = $this->seedPanel();
        $expected = ['data' => [[
            'id' => $claimId,
            'bookingId' => $c['bookingId'],
            'folio' => $c['folio'],
            'type' => 'noncompliance',
            'description' => 'La cena terminó antes de lo acordado.',
            'status' => 'open',
            'resolution' => null,
            'openedByName' => 'Valeria Moreno',
            'allyName' => 'Mariana Ortega',
            'evidencePaths' => ['claims/foto-1.jpg'],
            'createdAt' => Json::date(MexicoTime::addMinutes($c['endsAt'], 10)),
        ]]];

        $this->actingAsWorld('admin')->getJson(self::API.'/admin/claims')->assertOk()->assertExactJson($expected);
        $this->actingAsWorld('admin')->getJson(self::API.'/admin/claims?status=open')->assertOk()->assertExactJson($expected);
        $this->actingAsWorld('admin')->getJson(self::API.'/admin/claims?status=resolved')->assertOk()->assertExactJson(['data' => []]);
        $this->assertApiError($this->actingAsWorld('admin')->getJson(self::API.'/admin/claims?status=cerrada'), 422, 'validation_failed');
    }

    public function test_lista_los_pagos_que_ya_proceden_por_aliado(): void
    {
        ['a' => $a] = $this->seedPanel();

        $this->actingAsWorld('admin')->getJson(self::API.'/admin/payouts/due')
            ->assertOk()
            ->assertExactJson(['data' => [[
                'allyId' => $this->world->allyId,
                'allyName' => 'Mariana Ortega',
                'clabe' => null,
                'gross' => 639_600,
                'pendingCharges' => 0,
                'bookings' => [[
                    'bookingId' => $a['bookingId'],
                    'folio' => $a['folio'],
                    'endedAt' => Json::date($a['endsAt']),
                    'allyPayout' => 639_600,
                ]],
            ]]]);
    }

    public function test_lista_las_liquidaciones_registradas_y_las_resenas_con_limite(): void
    {
        ['a' => $a] = $this->seedPanel();
        $paidAt = new DateTimeImmutable('2027-02-12T17:30:00.000Z');
        $payoutId = $this->service(RegisterPayout::class)->execute(new RegisterPayoutInput(
            allyId: $this->world->allyId,
            bookingIds: [$a['bookingId']],
            transferReference: 'SPEI-77',
            actor: $this->world->actors['admin'],
            paidAt: $paidAt,
        ))->unwrap()->payoutId;

        $this->actingAsWorld('admin')->getJson(self::API.'/admin/payouts?limit=10')
            ->assertOk()
            ->assertExactJson(['data' => [[
                'id' => $payoutId,
                'allyName' => 'Mariana Ortega',
                'amount' => 639_600,
                'paidAt' => '2027-02-12T17:30:00.000Z',
                'transferReference' => 'SPEI-77',
                'folios' => [$a['folio']],
            ]]]);
        $this->actingAsWorld('admin')->getJson(self::API.'/admin/payouts')->assertOk()->assertJsonCount(1, 'data');

        $reviewId = DB::table('reviews')->value('id');
        $this->actingAsWorld('admin')->getJson(self::API.'/admin/reviews?limit=5')
            ->assertOk()
            ->assertExactJson(['data' => [[
                'id' => $reviewId,
                'allyName' => 'Mariana Ortega',
                'reviewerName' => 'Valeria Moreno',
                'rating' => 5,
                'comment' => 'Excelente',
                'visible' => true,
                'createdAt' => Json::date(MexicoTime::addMinutes($a['endsAt'], 1)),
            ]]]);
        $this->assertApiError($this->actingAsWorld('admin')->getJson(self::API.'/admin/reviews?limit=0'), 422, 'validation_failed');
        $this->assertApiError($this->actingAsWorld('admin')->getJson(self::API.'/admin/payouts?limit=abc'), 422, 'validation_failed');
    }

    public function test_sin_datos_las_listas_son_vacias_y_los_contadores_cero(): void
    {
        $this->actingAsWorld('admin')->getJson(self::API.'/admin/counts')->assertOk()->assertExactJson(['data' => [
            'pendingApplications' => 0,
            'pendingRefunds' => 0,
            'openClaims' => 0,
            'paymentAnomalies' => 0,
            'duePayoutBookings' => 0,
        ]]);
        foreach (['/admin/applications', '/admin/refunds/pending', '/admin/payments/anomalies', '/admin/claims', '/admin/payouts/due', '/admin/payouts', '/admin/reviews'] as $path) {
            $this->actingAsWorld('admin')->getJson(self::API.$path)->assertOk()->assertExactJson(['data' => []]);
        }
    }

    public function test_las_lecturas_son_solo_del_administrador_403_y_exigen_sesion_401(): void
    {
        foreach (self::READS as $path) {
            foreach (['diner', 'ally'] as $who) {
                $this->assertApiError($this->actingAsWorld($who)->getJson(self::API.$path), 403, 'forbidden');
            }
            $this->assertApiError($this->asGuest()->getJson(self::API.$path), 401, 'unauthenticated');
        }
        // El rol se revisa antes que los parámetros: a quien no es administrador no se le dice qué estaba mal.
        $this->assertApiError($this->actingAsWorld('diner')->getJson(self::API.'/admin/reviews?limit=0'), 403, 'forbidden');
        $this->assertSame(Time::NOW, self::NOW);
    }
}
