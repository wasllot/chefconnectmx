<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\NewRefund;
use App\Application\Ports\RefundStatus;
use App\Application\Ports\UnsettledAllyCharge;
use App\Domain\Booking\BookingStatus;
use App\Domain\Booking\CancelledBy;
use App\Domain\Payment\PaymentAnomaly;
use App\Domain\Payment\PaymentSnapshot;
use App\Domain\Payment\PaymentStatus;
use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\Money;
use App\Infrastructure\Persistence\MySqlAuditLog;
use App\Infrastructure\Persistence\MySqlBookingRepository;
use App\Infrastructure\Persistence\MySqlPaymentRepository;
use App\Infrastructure\Persistence\MySqlRefundRepository;
use App\Infrastructure\Persistence\MySqlWebhookEventRepository;
use Illuminate\Support\Facades\DB;
use Tests\IntegrationTestCase;
use Tests\Support\Time;
use Tests\Support\World;

/** Pagos, reembolsos, eventos de webhook y bitácora (equivale a `postgres-support-repositories.ts`). */
final class MySqlSupportRepositoriesTest extends IntegrationTestCase
{
    use BookingFixtures;

    private World $world;

    private MySqlPaymentRepository $payments;

    private MySqlRefundRepository $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->world = $this->seedWorld();
        $this->payments = $this->app->make(MySqlPaymentRepository::class);
        $this->refunds = $this->app->make(MySqlRefundRepository::class);

        $bookings = $this->app->make(MySqlBookingRepository::class);
        $bookings->insert($this->aBooking($this->world, 1, ['status' => BookingStatus::Confirmed]));
        $bookings->insert($this->aBooking($this->world, 2, ['allyId' => $this->world->otherAllyId]));
    }

    // ---- Pagos -----------------------------------------------------------------------------

    public function test_el_upsert_de_un_pago_es_idempotente_por_pago_y_conserva_la_anomalia(): void
    {
        $first = $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-1', PaymentStatus::Pending), PaymentAnomaly::AmountMismatch);

        $this->assertSame(self::bookingId(1), $first->bookingId);
        $this->assertSame('mp-1', $first->providerPaymentId);
        $this->assertSame(PaymentStatus::Pending, $first->status);
        $this->assertSame(600_000, $first->amount->cents);
        $this->assertSame(PaymentAnomaly::AmountMismatch, $first->anomaly);

        $this->clock->advanceHours(1);
        $second = $this->payments->upsert(
            self::bookingId(1),
            $this->snapshot('mp-1', PaymentStatus::Approved, paidAt: $this->clock->now(), fee: 21_000, amount: 599_000),
            null,
        );

        // Misma fila (misma llave), datos de la última notificación y la anomalía anterior intacta.
        $this->assertSame($first->id, $second->id);
        $this->assertSame(PaymentStatus::Approved, $second->status);
        $this->assertSame(599_000, $second->amount->cents);
        $this->assertSame(21_000, $second->gatewayFee->cents);
        $this->assertSame(PaymentAnomaly::AmountMismatch, $second->anomaly);
        $this->assertSame(1, DB::table('payments')->count());

        $row = DB::table('payments')->where('id', $first->id)->first();
        $this->assertNotNull($row);
        $this->assertSame('2027-01-10 18:00:00.000', $row->created_at);
        $this->assertSame('2027-01-10 19:00:00.000', $row->updated_at);
        $this->assertSame('2027-01-10 19:00:00.000', $row->paid_at);
        $this->assertJsonObject(['id' => 'mp-1', 'status' => 'approved'], $row->raw);
        $this->assertEquals($second, $this->payments->findById($first->id));
    }

    public function test_una_anomalia_nueva_si_se_registra_sobre_el_mismo_pago(): void
    {
        $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-1', PaymentStatus::Approved), null);
        $flagged = $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-1', PaymentStatus::Approved), PaymentAnomaly::DuplicatePayment);

        $this->assertSame(PaymentAnomaly::DuplicatePayment, $flagged->anomaly);
    }

    public function test_find_approved_for_devuelve_el_pago_aprobado_sin_anomalias(): void
    {
        $this->assertNull($this->payments->findApprovedFor(self::bookingId(1)));

        $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-rejected', PaymentStatus::Rejected), null);
        $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-anomaly', PaymentStatus::Approved, paidAt: Time::hoursFromNow(-2)), PaymentAnomaly::AmountMismatch);
        $this->assertNull($this->payments->findApprovedFor(self::bookingId(1)));

        $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-late', PaymentStatus::Approved, paidAt: Time::hoursFromNow(-1)), null);
        $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-ok', PaymentStatus::Approved, paidAt: Time::hoursFromNow(-3)), null);

        $this->assertSame('mp-ok', $this->payments->findApprovedFor(self::bookingId(1))?->providerPaymentId);
        $this->assertNull($this->payments->findApprovedFor(self::bookingId(2)));
        $this->assertNull($this->payments->findById('00000000-0000-4000-8000-999999999999'));
    }

    // ---- Reembolsos ------------------------------------------------------------------------

    public function test_crea_y_lista_reembolsos_pendientes_por_antiguedad(): void
    {
        $paymentId = $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-1', PaymentStatus::Approved), null)->id;

        $created = $this->refunds->create($this->newRefund('r1', $paymentId, 300_000));
        $this->clock->advanceHours(1);
        $this->refunds->create($this->newRefund('r2', null, 100_000, allyCharge: 21_000));

        $this->assertSame(RefundStatus::Pending, $created->status);
        $this->assertNull($created->providerRefundId);
        $this->assertEquals($created, $this->refunds->findById($created->id));
        $this->assertNull($this->refunds->findById(self::refundId('nope')));
        $this->assertSame([self::refundId('r1'), self::refundId('r2')], array_map(static fn ($r): string => $r->id, $this->refunds->findPending()));

        $row = DB::table('refunds')->where('id', self::refundId('r1'))->first();
        $this->assertNotNull($row);
        $this->assertSame('cancelación del comensal', $row->reason);
        $this->assertSame('diner', $row->cancelled_by);
        $this->assertSame('diner', $row->gateway_fee_borne_by);
        $this->assertSame('2027-01-10 18:00:00.000', $row->created_at);
    }

    public function test_total_requested_for_suma_lo_pedido_o_ejecutado_sin_los_fallidos(): void
    {
        $paymentId = $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-1', PaymentStatus::Approved), null)->id;
        $otherPayment = $this->payments->upsert(self::bookingId(1), $this->snapshot('mp-2', PaymentStatus::Approved), null)->id;
        $this->assertSame(0, $this->refunds->totalRequestedFor($paymentId)->cents);

        $this->refunds->create($this->newRefund('r1', $paymentId, 300_000));
        $this->refunds->create($this->newRefund('r2', $paymentId, 100_000));
        $this->refunds->create($this->newRefund('r3', $paymentId, 50_000));
        $this->refunds->create($this->newRefund('r4', $otherPayment, 70_000));
        $this->refunds->markExecuted(self::refundId('r1'), 'mp-refund-1', $this->world->adminId, Time::now());
        DB::table('refunds')->where('id', self::refundId('r3'))->update(['status' => RefundStatus::Failed->value]);

        $this->assertSame(400_000, $this->refunds->totalRequestedFor($paymentId)->cents);
        $this->assertSame(70_000, $this->refunds->totalRequestedFor($otherPayment)->cents);
    }

    public function test_cargos_al_aliado_sin_liquidar_y_su_marcado(): void
    {
        $this->refunds->create($this->newRefund('r1', null, 300_000));
        $this->clock->advanceHours(1);
        $this->refunds->create($this->newRefund('r2', null, 100_000, allyCharge: 21_000));
        $this->clock->advanceHours(1);
        $this->refunds->create($this->newRefund('r3', null, 100_000, allyCharge: 5_000));
        $this->refunds->create($this->newRefund('r4', null, 100_000, allyCharge: 9_000, bookingId: self::bookingId(2)));

        $this->assertEquals([
            new UnsettledAllyCharge(self::refundId('r2'), Money::fromCents(21_000)),
            new UnsettledAllyCharge(self::refundId('r3'), Money::fromCents(5_000)),
        ], $this->refunds->unsettledAllyCharges($this->world->allyId));
        $this->assertEquals(
            [new UnsettledAllyCharge(self::refundId('r4'), Money::fromCents(9_000))],
            $this->refunds->unsettledAllyCharges($this->world->otherAllyId),
        );

        $payoutId = '00000000-0000-4000-c000-000000000001';
        DB::table('payouts')->insert([
            'id' => $payoutId, 'ally_id' => $this->world->allyId, 'amount_cents' => 1, 'paid_at' => '2027-01-10 18:00:00.000',
            'transfer_reference' => 'SPEI-1', 'registered_by' => null, 'created_at' => '2027-01-10 18:00:00.000',
        ]);
        $this->clock->advanceHours(1);
        $this->refunds->markAllyChargesSettled([self::refundId('r2')], $payoutId);
        $this->refunds->markAllyChargesSettled([], $payoutId);

        $this->assertEquals(
            [new UnsettledAllyCharge(self::refundId('r3'), Money::fromCents(5_000))],
            $this->refunds->unsettledAllyCharges($this->world->allyId),
        );
        $row = DB::table('refunds')->where('id', self::refundId('r2'))->first();
        $this->assertNotNull($row);
        $this->assertSame($payoutId, $row->ally_charge_payout_id);
        $this->assertSame('2027-01-10 21:00:00.000', $row->updated_at);
    }

    public function test_mark_executed_registra_la_ejecucion_en_la_pasarela(): void
    {
        $this->refunds->create($this->newRefund('r1', null, 300_000));
        $this->clock->advanceHours(2);

        $this->refunds->markExecuted(self::refundId('r1'), 'mp-refund-1', $this->world->adminId, Time::hoursFromNow(1));

        $record = $this->refunds->findById(self::refundId('r1'));
        $this->assertSame(RefundStatus::Executed, $record?->status);
        $this->assertSame('mp-refund-1', $record->providerRefundId);
        $this->assertSame([], $this->refunds->findPending());

        $row = DB::table('refunds')->where('id', self::refundId('r1'))->first();
        $this->assertNotNull($row);
        $this->assertSame($this->world->adminId, $row->executed_by);
        $this->assertSame('2027-01-10 19:00:00.000', $row->executed_at);
        $this->assertSame('2027-01-10 20:00:00.000', $row->updated_at);
    }

    // ---- Webhook y bitácora ----------------------------------------------------------------

    public function test_cada_evento_de_webhook_se_registra_una_sola_vez(): void
    {
        $events = $this->app->make(MySqlWebhookEventRepository::class);

        $this->assertTrue($events->registerOnce('mercadopago', 'payment:1'));
        $this->assertFalse($events->registerOnce('mercadopago', 'payment:1'));
        $this->assertTrue($events->registerOnce('otra', 'payment:1'));
        $this->assertTrue($events->registerOnce('mercadopago', 'payment:2'));

        $this->assertSame(3, DB::table('webhook_events')->count());
        $this->assertSame('2027-01-10 18:00:00.000', DB::table('webhook_events')->where('event_key', 'payment:1')->value('received_at'));
    }

    public function test_la_bitacora_guarda_quien_que_y_el_detalle_como_objeto_json(): void
    {
        $audit = $this->app->make(MySqlAuditLog::class);

        $audit->record(new AuditEntry($this->world->adminId, 'refund.executed', 'refund', 'r1', ['amountCents' => 300_000, 'note' => 'ñ']));
        $this->clock->advanceHours(1);
        $audit->record(new AuditEntry(null, 'payment.anomaly', 'payment', 'p1'));

        $rows = DB::table('audit_log')->orderBy('id')->get();
        $this->assertCount(2, $rows);
        $this->assertSame($this->world->adminId, $rows[0]->actor_id);
        $this->assertSame('refund.executed', $rows[0]->action);
        $this->assertSame('refund', $rows[0]->entity);
        $this->assertSame('r1', $rows[0]->entity_id);
        $this->assertJsonObject(['amountCents' => 300_000, 'note' => 'ñ'], $rows[0]->detail);
        $this->assertSame('2027-01-10 18:00:00.000', $rows[0]->created_at);
        $this->assertNull($rows[1]->actor_id);
        $this->assertSame('{}', str_replace(' ', '', (string) $rows[1]->detail));
        $this->assertSame('2027-01-10 19:00:00.000', $rows[1]->created_at);
    }

    // ---- Auxiliares ------------------------------------------------------------------------

    private function snapshot(
        string $providerPaymentId,
        PaymentStatus $status,
        ?\DateTimeImmutable $paidAt = null,
        int $fee = 0,
        int $amount = 600_000,
    ): PaymentSnapshot {
        return new PaymentSnapshot(
            provider: 'mercadopago',
            providerPaymentId: $providerPaymentId,
            status: $status,
            amount: Money::fromCents($amount),
            currency: 'MXN',
            gatewayFee: Money::fromCents($fee),
            externalReference: self::folio(1),
            paidAt: $paidAt,
            raw: ['id' => $providerPaymentId, 'status' => $status->value],
        );
    }

    private static function refundId(string $name): string
    {
        return '00000000-0000-4000-d000-'.str_pad(bin2hex(substr($name, 0, 6)), 12, '0', STR_PAD_LEFT);
    }

    private function newRefund(string $name, ?string $paymentId, int $amount, int $allyCharge = 0, ?string $bookingId = null): NewRefund
    {
        $allyCancels = $allyCharge > 0;

        return new NewRefund(
            id: self::refundId($name),
            bookingId: $bookingId ?? self::bookingId(1),
            paymentId: $paymentId,
            amount: Money::fromCents($amount),
            reason: $allyCancels ? 'cancelación del aliado' : 'cancelación del comensal',
            cancelledBy: $allyCancels ? CancelledBy::Ally : CancelledBy::Diner,
            gatewayFeeBorneBy: $allyCancels ? GatewayFeeBearer::Ally : GatewayFeeBearer::Diner,
            allyCharge: Money::fromCents($allyCharge),
        );
    }
}
