<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\Ports\AllyManagementRepository;
use App\Application\Ports\AllyStudioRepository;
use App\Application\Ports\ClaimStatus;
use App\Application\Ports\NewAllyApplication;
use App\Application\Ports\NewAllyDocument;
use App\Application\Ports\NewPayout;
use App\Application\Ports\PayoutRepository;
use App\Application\ReadModels\AdminCounts;
use App\Application\ReadModels\AdminReader;
use App\Application\ReadModels\DuePayoutGroup;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\ClaimType;
use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\MySqlAdminReader;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * `MySqlAdminReader`: cada lista del panel de administración, en especial los contadores y las liquidaciones pendientes
 * (plazo de 48 h, una reclamación abierta retiene, cargos pendientes del aliado y CLABE descifrada).
 */
final class MySqlAdminReaderTest extends IntegrationTestCase
{
    use BackOfficeFixtures;

    private const DELAY_HOURS = 48;

    private World $world;

    private AdminReader $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        $this->admin = $this->app->make(AdminReader::class);
    }

    public function test_el_proveedor_enlaza_el_adaptador_de_mysql(): void
    {
        $this->assertInstanceOf(MySqlAdminReader::class, $this->admin);
    }

    public function test_sin_datos_todo_esta_en_cero_o_vacio(): void
    {
        $this->assertEquals(new AdminCounts(0, 0, 0, 0, 0), $this->admin->counts(Time::now(), self::DELAY_HOURS));
        $this->assertSame([], $this->admin->listApplications([AllyStatus::Pending]));
        $this->assertSame([], $this->admin->listApplications([]));
        $this->assertSame([], $this->admin->listPendingRefunds());
        $this->assertSame([], $this->admin->listPaymentAnomalies());
        $this->assertSame([], $this->admin->listClaims(ClaimStatus::Open));
        $this->assertSame([], $this->admin->listDuePayouts(Time::now(), self::DELAY_HOURS));
        $this->assertSame([], $this->admin->listPayouts(10));
        $this->assertSame([], $this->admin->listReviews(10));
        $this->assertNull($this->admin->findDocument('00000000-0000-4000-b000-000000000999'));
    }

    public function test_cuenta_lo_pendiente(): void
    {
        $w = $this->world;
        $this->apply();

        // Reembolsos: solo cuentan los pendientes.
        $cancelled = $this->insertBooking($w, 'cancelled', Time::daysFromNow(30));
        $this->insertRefund($cancelled['id'], null, 'pending');
        $this->insertRefund($cancelled['id'], null, 'executed');

        // Anomalías: sin reembolso o con uno fallido cuentan; con uno en curso (o ejecutado) ya no; sin anomalía, nunca.
        $paid = $this->insertBooking($w, 'confirmed', Time::daysFromNow(20));
        $this->insertPayment($paid['id']);
        $this->insertPayment($paid['id'], PaymentAnomaly::DuplicatePayment->value);
        $failedRefund = $this->insertPayment($paid['id'], PaymentAnomaly::AmountMismatch->value);
        $this->insertRefund($paid['id'], $failedRefund, 'failed');
        $handled = $this->insertPayment($paid['id'], PaymentAnomaly::DuplicatePayment->value);
        $this->insertRefund($paid['id'], $handled, 'executed');

        // Reclamaciones: solo las abiertas.
        $claimed = $this->insertBooking($w, 'completed', Time::hoursFromNow(-60));
        $this->insertClaim($w, $claimed['id'], 'open');
        $resolved = $this->insertBooking($w, 'completed', Time::hoursFromNow(-60));
        $this->insertClaim($w, $resolved['id'], 'resolved');

        // Liquidaciones debidas: concluidas hace 48 h o más y sin reclamación abierta.
        $this->insertBooking($w, 'completed', Time::hoursFromNow(-self::DELAY_HOURS)); // justo en el plazo
        $this->insertBooking($w, 'completed', Time::hoursFromNow(-47)); // aún no
        $this->insertBooking($w, 'confirmed', Time::hoursFromNow(-100)); // no concluida
        $this->insertBooking($w, 'settled', Time::hoursFromNow(-100)); // ya liquidada

        $this->assertEquals(new AdminCounts(
            pendingApplications: 1,
            pendingRefunds: 1,
            openClaims: 1,
            paymentAnomalies: 2,
            duePayoutBookings: 2, // la de la reclamación resuelta y la que cumple justo el plazo
        ), $this->admin->counts(Time::now(), self::DELAY_HOURS));
    }

    public function test_lista_las_solicitudes_con_documentos_y_curp_rfc_descifrados(): void
    {
        $allyId = $this->apply();

        $this->assertSame([], $this->admin->listApplications([AllyStatus::Rejected]));
        $applications = $this->admin->listApplications([AllyStatus::Pending, AllyStatus::Rejected]);

        $this->assertCount(1, $applications);
        $view = $applications[0];
        $this->assertSame([$allyId, 'Thomas Reed', AllyType::Mixologist, AllyStatus::Pending, 3], [
            $view->allyId, $view->displayName, $view->type, $view->status, $view->experienceYears,
        ]);
        $this->assertSame(['en'], $view->languages);
        $this->assertSame(['Thomas Reed', 'thomas.reed@example.test', '+52 322 000 0000'], [
            $view->applicantName, $view->applicantEmail, $view->applicantPhone,
        ]);
        $this->assertSame(['REXT900101HNEDXH09', 'RETH900101AB1'], [$view->curp, $view->rfc]);
        $this->assertNull($view->reviewNote);
        $this->assertEquals(Time::now(), $view->createdAt);
        $this->assertSame(
            [AllyDocumentType::Ine, AllyDocumentType::Cv],
            array_map(static fn ($d): AllyDocumentType => $d->type, $view->documents),
        );
        $this->assertSame('ine.pdf', $view->documents[0]->fileName);

        $document = $this->admin->findDocument($view->documents[1]->id);
        $this->assertNotNull($document);
        $this->assertSame([$allyId, 'ally-documents/cv.pdf', 'cv.pdf'], [$document->allyId, $document->path, $document->fileName]);
    }

    public function test_una_curp_ilegible_sale_como_null_sin_romper_la_lista(): void
    {
        $allyId = $this->apply();
        DB::table('ally_private_details')->where('ally_id', $allyId)->update(['curp' => 'no-es-un-cifrado']);

        $view = $this->admin->listApplications([AllyStatus::Pending])[0];

        $this->assertNull($view->curp);
        $this->assertSame('RETH900101AB1', $view->rfc);
        $this->assertTrue($this->logger->has('error', 'curp'));
    }

    public function test_lista_los_aliados_por_nombre_con_sus_avisos(): void
    {
        $this->apply(); // pendiente: no aparece
        $management = $this->app->make(AllyManagementRepository::class);
        $management->addWarning($this->world->allyId, 'Pago directo', $this->world->adminId);
        $management->addWarning($this->world->allyId, 'Reincidió', $this->world->adminId);
        $management->setPublished($this->world->otherAllyId, null);

        $rows = $this->admin->listAllies();

        $this->assertSame(['Diego Salazar', 'Mariana Ortega'], array_map(static fn ($r): string => $r->displayName, $rows));
        $this->assertSame(['diego-salazar', AllyType::Chef, AllyStatus::Approved, false, 'diego.salazar@example.test', 0], [
            $rows[0]->slug, $rows[0]->type, $rows[0]->status, $rows[0]->published, $rows[0]->email, $rows[0]->warnings,
        ]);
        $this->assertSame([$this->world->allyId, true, 2], [$rows[1]->allyId, $rows[1]->published, $rows[1]->warnings]);
    }

    public function test_lista_los_reembolsos_pendientes_y_las_anomalias(): void
    {
        $w = $this->world;
        $booking = $this->insertBooking($w, 'cancelled', Time::daysFromNow(30));
        $payment = $this->insertPayment($booking['id'], null);
        $later = $this->insertRefund($booking['id'], $payment, 'pending', 100_000, 30_000, createdAt: Time::hoursFromNow(1));
        $earlier = $this->insertRefund($booking['id'], $payment, 'pending', 750_000);
        $this->insertRefund($booking['id'], $payment, 'executed');

        $refunds = $this->admin->listPendingRefunds();
        $this->assertSame([$earlier, $later], array_map(static fn ($r): string => $r->id, $refunds));
        $this->assertSame([$booking['id'], $booking['folio'], 'Valeria Moreno', 750_000, 0, 'Cancelación del comensal'], [
            $refunds[0]->bookingId, $refunds[0]->folio, $refunds[0]->dinerName, $refunds[0]->amount->cents,
            $refunds[0]->allyCharge->cents, $refunds[0]->reason,
        ]);
        $this->assertSame(30_000, $refunds[1]->allyCharge->cents);
        $this->assertEquals(Time::hoursFromNow(1), $refunds[1]->createdAt);

        $paid = $this->insertBooking($w, 'confirmed', Time::daysFromNow(20));
        $second = $this->insertPayment($paid['id'], PaymentAnomaly::AmountMismatch->value, 500_000, Time::hoursFromNow(2));
        $first = $this->insertPayment($paid['id'], PaymentAnomaly::DuplicatePayment->value, 780_000, Time::hoursFromNow(1));

        $anomalies = $this->admin->listPaymentAnomalies();
        $this->assertSame([$first, $second], array_map(static fn ($a): string => $a->paymentId, $anomalies));
        $this->assertSame([$paid['folio'], PaymentAnomaly::DuplicatePayment, 'MP-'.$first, 780_000, 780_000, 'Valeria Moreno'], [
            $anomalies[0]->folio, $anomalies[0]->anomaly, $anomalies[0]->providerPaymentId, $anomalies[0]->amount->cents,
            $anomalies[0]->bookingTotal->cents, $anomalies[0]->dinerName,
        ]);
        $this->assertSame(500_000, $anomalies[1]->amount->cents);
    }

    public function test_lista_reclamaciones_abiertas_las_mas_antiguas_primero_y_resueltas_las_mas_recientes(): void
    {
        $w = $this->world;
        $booking = $this->insertBooking($w, 'completed', Time::hoursFromNow(-5));
        $openOld = $this->insertClaim($w, $booking['id'], 'open', Time::hoursFromNow(-3));
        $openNew = $this->insertClaim($w, $booking['id'], 'open', Time::hoursFromNow(-1));
        $resolvedOld = $this->insertClaim($w, $booking['id'], 'resolved', Time::hoursFromNow(-4));
        $resolvedNew = $this->insertClaim($w, $booking['id'], 'resolved', Time::hoursFromNow(-2));
        DB::table('claims')->where('id', $openOld)->update(['evidence_paths' => Sql::json(['claims/a.jpg'])]);

        $open = $this->admin->listClaims(ClaimStatus::Open);
        $this->assertSame([$openOld, $openNew], array_map(static fn ($c): string => $c->id, $open));
        $this->assertSame(
            [$booking['id'], $booking['folio'], ClaimType::Noncompliance, ClaimStatus::Open, null, 'Valeria Moreno', 'Mariana Ortega', ['claims/a.jpg']],
            [$open[0]->bookingId, $open[0]->folio, $open[0]->type, $open[0]->status, $open[0]->resolution, $open[0]->openedByName, $open[0]->allyName, $open[0]->evidencePaths],
        );
        $this->assertEquals(Time::hoursFromNow(-3), $open[0]->createdAt);

        $resolved = $this->admin->listClaims(ClaimStatus::Resolved);
        $this->assertSame([$resolvedNew, $resolvedOld], array_map(static fn ($c): string => $c->id, $resolved));
        $this->assertSame('Sin incumplimiento comprobado', $resolved[0]->resolution);
    }

    public function test_liquidaciones_pendientes_por_aliado_con_plazo_reclamaciones_y_cargos(): void
    {
        $w = $this->world;
        $now = Time::now();
        $studio = $this->app->make(AllyStudioRepository::class);
        $studio->setPayoutAccount($w->allyId, '002010077777777771');

        // Mariana: dos debidas (la más antigua primero), una retenida por reclamación abierta y una que aún no cumple 48 h.
        $older = $this->insertBooking($w, 'completed', Time::hoursFromNow(-72));
        $newer = $this->insertBooking($w, 'completed', Time::hoursFromNow(-self::DELAY_HOURS));
        $held = $this->insertBooking($w, 'completed', Time::hoursFromNow(-80));
        $this->insertClaim($w, $held['id'], 'open');
        $this->insertBooking($w, 'completed', Time::hoursFromNow(-47));
        // Diego (sin CLABE): una debida que terminó después de la más antigua de Mariana.
        $diego = $this->insertBooking($w, 'completed', Time::hoursFromNow(-60), [
            'ally_id' => $w->otherAllyId, 'price_per_person_cents' => 100_000, 'total_cents' => 400_000,
            'commission_cents' => 72_000, 'ally_payout_cents' => 328_000,
        ]);

        // Cargos de Mariana: uno pendiente cuenta; uno ya descontado en una liquidación anterior y uno en cero no.
        $cancelled = $this->insertBooking($w, 'cancelled', Time::daysFromNow(10));
        $this->insertRefund($cancelled['id'], null, 'pending', 750_000, 30_000);
        $this->insertRefund($cancelled['id'], null, 'executed', 750_000, 0);
        $previous = $this->insertBooking($w, 'settled', Time::hoursFromNow(-300));
        $this->app->make(PayoutRepository::class)->create(new NewPayout(
            '00000000-0000-4000-b000-000000000401', $w->allyId, Money::fromCents(609_600), Time::hoursFromNow(-200),
            'SPEI-1', $w->adminId, [$previous['id']],
        ));
        $this->insertRefund($cancelled['id'], null, 'executed', 750_000, 30_000, '00000000-0000-4000-b000-000000000401');

        $groups = $this->admin->listDuePayouts($now, self::DELAY_HOURS);

        $this->assertSame([$w->allyId, $w->otherAllyId], array_map(static fn (DuePayoutGroup $g): string => $g->allyId, $groups));
        [$mariana, $diegoGroup] = $groups;
        $this->assertSame('Mariana Ortega', $mariana->allyName);
        $this->assertSame('002010077777777771', $mariana->clabe);
        $this->assertSame(2 * 639_600, $mariana->gross->cents);
        $this->assertSame(30_000, $mariana->pendingCharges->cents);
        $this->assertSame([$older['folio'], $newer['folio']], array_map(static fn ($b): string => $b->folio, $mariana->bookings));
        $this->assertSame($older['id'], $mariana->bookings[0]->bookingId);
        $this->assertEquals(Time::hoursFromNow(-72), $mariana->bookings[0]->endedAt);
        $this->assertSame(639_600, $mariana->bookings[0]->allyPayout->cents);

        $this->assertSame(['Diego Salazar', null, 328_000, 0], [
            $diegoGroup->allyName, $diegoGroup->clabe, $diegoGroup->gross->cents, $diegoGroup->pendingCharges->cents,
        ]);
        $this->assertSame([$diego['folio']], array_map(static fn ($b): string => $b->folio, $diegoGroup->bookings));
        $this->assertSame(3, $this->admin->counts($now, self::DELAY_HOURS)->duePayoutBookings);

        // Al resolverse la reclamación, la reserva retenida también procede (y es la más antigua de Mariana).
        DB::table('claims')->where('booking_id', $held['id'])->update(['status' => 'resolved']);
        $this->assertSame(
            [$held['folio'], $older['folio'], $newer['folio']],
            array_map(static fn ($b): string => $b->folio, $this->admin->listDuePayouts($now, self::DELAY_HOURS)[0]->bookings),
        );
    }

    public function test_lista_las_liquidaciones_registradas_con_sus_folios_la_mas_reciente_primero(): void
    {
        $w = $this->world;
        $payouts = $this->app->make(PayoutRepository::class);
        $a = $this->insertBooking($w, 'settled', Time::hoursFromNow(-100));
        $b = $this->insertBooking($w, 'settled', Time::hoursFromNow(-90));
        $c = $this->insertBooking($w, 'settled', Time::hoursFromNow(-80));
        $payouts->create(new NewPayout('00000000-0000-4000-b000-000000000501', $w->allyId, Money::fromCents(1_279_200), Time::hoursFromNow(-40), 'SPEI-1', $w->adminId, [$b['id'], $a['id']]));
        $payouts->create(new NewPayout('00000000-0000-4000-b000-000000000502', $w->allyId, Money::fromCents(639_600), Time::hoursFromNow(-20), 'SPEI-2', $w->adminId, [$c['id']]));

        $rows = $this->admin->listPayouts(10);

        $this->assertSame(['SPEI-2', 'SPEI-1'], array_map(static fn ($p): string => $p->transferReference, $rows));
        $this->assertSame(['Mariana Ortega', 639_600, [$c['folio']]], [$rows[0]->allyName, $rows[0]->amount->cents, $rows[0]->folios]);
        $this->assertEquals(Time::hoursFromNow(-20), $rows[0]->paidAt);
        $this->assertEqualsCanonicalizing([$a['folio'], $b['folio']], $rows[1]->folios);
        $this->assertCount(1, $this->admin->listPayouts(1));
    }

    public function test_lista_las_resenas_recientes_incluidas_las_ocultas(): void
    {
        $w = $this->world;
        foreach ([[-3, 5, true, 'Excelente'], [-1, 2, false, null], [-2, 4, true, 'Muy bien']] as $i => [$hours, $rating, $visible, $comment]) {
            $booking = $this->insertBooking($w, 'completed', Time::hoursFromNow(-10 - $i));
            DB::table('reviews')->insert([
                'id' => '00000000-0000-4000-b000-00000000060'.$i, 'booking_id' => $booking['id'], 'ally_id' => $w->allyId,
                'reviewer_id' => $w->dinerId, 'rating' => $rating, 'comment' => $comment, 'visible' => $visible,
                'created_at' => Sql::dateTime(Time::hoursFromNow($hours)),
            ]);
        }

        $rows = $this->admin->listReviews(10);

        $this->assertSame([2, 4, 5], array_map(static fn ($r): int => $r->rating, $rows));
        $this->assertSame(['Mariana Ortega', 'Valeria Moreno', null, false], [
            $rows[0]->allyName, $rows[0]->reviewerName, $rows[0]->comment, $rows[0]->visible,
        ]);
        $this->assertTrue($rows[1]->visible);
        $this->assertEquals(Time::hoursFromNow(-1), $rows[0]->createdAt);
        $this->assertCount(2, $this->admin->listReviews(2));
    }

    /** Solicitud de alta pendiente de Thomas Reed con dos documentos; devuelve el id del aliado. */
    private function apply(): string
    {
        $allyId = '00000000-0000-4000-b000-000000000100';
        $this->app->make(AllyManagementRepository::class)->createApplication(new NewAllyApplication(
            allyId: $allyId,
            userId: $this->world->otherDinerId,
            type: AllyType::Mixologist,
            slug: 'thomas-reed',
            displayName: 'Thomas Reed',
            experienceYears: 3,
            languages: ['en'],
            transport: null,
            certifications: null,
            curp: 'REXT900101HNEDXH09',
            rfc: 'RETH900101AB1',
            documents: [
                new NewAllyDocument(AllyDocumentType::Ine, 'ally-documents/ine.pdf', 'ine.pdf'),
                new NewAllyDocument(AllyDocumentType::Cv, 'ally-documents/cv.pdf', 'cv.pdf'),
            ],
        ));

        return $allyId;
    }
}
