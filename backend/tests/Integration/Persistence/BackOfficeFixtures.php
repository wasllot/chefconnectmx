<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\Time;
use Tests\Support\World;

/**
 * Inserciones directas para las pruebas de los adaptadores de administración y postventa: reservas en cualquier estado, pagos,
 * reembolsos y reclamaciones, sin pasar por los casos de uso (aquí se prueba el SQL, no las reglas).
 */
trait BackOfficeFixtures
{
    private int $fixtureSequence = 0;

    protected function fixtureId(): string
    {
        $this->fixtureSequence++;

        return sprintf('00000000-0000-4000-a000-%012d', $this->fixtureSequence);
    }

    /**
     * Reserva de 4 personas a $1,950 (total $7,800; comisión 18 % = $1,404; pago al aliado $6,396) que termina en `$endsAt`.
     *
     * @param  array<string, mixed>  $overrides  Columnas a sobrescribir.
     * @return array{id: string, folio: string}
     */
    protected function insertBooking(World $world, string $status, DateTimeImmutable $endsAt, array $overrides = []): array
    {
        $id = $this->fixtureId();
        $folio = 'CCMX-FX'.str_pad((string) $this->fixtureSequence, 4, '0', STR_PAD_LEFT);
        $now = Sql::dateTime(Time::now());

        DB::table('bookings')->insert($overrides + [
            'id' => $id,
            'folio' => $folio,
            'diner_id' => $world->dinerId,
            'ally_id' => $world->allyId,
            'package_id' => $world->packageId,
            'zone_id' => $world->zoneId,
            'starts_at' => Sql::dateTime(Time::hoursFromNow(-3, $endsAt)),
            'ends_at' => Sql::dateTime($endsAt),
            'address' => 'Calle Mar 12, Sayulita',
            'guests' => 4,
            'has_health_restrictions' => false,
            'terms_version' => 'terms-test',
            'terms_accepted_at' => $now,
            'price_per_person_cents' => 195_000,
            'total_cents' => 780_000,
            'commission_cents' => 140_400,
            'ally_payout_cents' => 639_600,
            'status' => $status,
            'acceptance_deadline' => $now,
            'non_refundable' => false,
            'created_at' => $now,
            'updated_at' => $now,
            'version' => 1,
        ]);

        return ['id' => $id, 'folio' => (string) ($overrides['folio'] ?? $folio)];
    }

    protected function insertPayment(
        string $bookingId,
        ?string $anomaly = null,
        int $amountCents = 780_000,
        ?DateTimeImmutable $createdAt = null,
    ): string {
        $id = $this->fixtureId();
        $at = Sql::dateTime($createdAt ?? Time::now());
        DB::table('payments')->insert([
            'id' => $id,
            'booking_id' => $bookingId,
            'provider' => 'mercadopago',
            'provider_payment_id' => 'MP-'.$id,
            'status' => 'approved',
            'amount_cents' => $amountCents,
            'currency' => 'MXN',
            'gateway_fee_cents' => 0,
            'anomaly' => $anomaly,
            'raw' => '{}',
            'paid_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return $id;
    }

    protected function insertRefund(
        string $bookingId,
        ?string $paymentId,
        string $status = 'pending',
        int $amountCents = 750_000,
        int $allyChargeCents = 0,
        ?string $allyChargePayoutId = null,
        ?DateTimeImmutable $createdAt = null,
    ): string {
        $id = $this->fixtureId();
        $at = Sql::dateTime($createdAt ?? Time::now());
        DB::table('refunds')->insert([
            'id' => $id,
            'booking_id' => $bookingId,
            'payment_id' => $paymentId,
            'amount_cents' => $amountCents,
            'reason' => 'Cancelación del comensal',
            'cancelled_by' => 'diner',
            'gateway_fee_borne_by' => 'diner',
            'ally_charge_cents' => $allyChargeCents,
            'ally_charge_payout_id' => $allyChargePayoutId,
            'status' => $status,
            'provider_refund_id' => null,
            'executed_by' => null,
            'executed_at' => null,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return $id;
    }

    protected function insertClaim(
        World $world,
        string $bookingId,
        string $status = 'open',
        ?DateTimeImmutable $createdAt = null,
        string $description = 'La cena terminó antes de lo acordado.',
    ): string {
        $id = $this->fixtureId();
        $at = Sql::dateTime($createdAt ?? Time::now());
        DB::table('claims')->insert([
            'id' => $id,
            'booking_id' => $bookingId,
            'opened_by' => $world->dinerId,
            'type' => 'noncompliance',
            'description' => $description,
            'evidence_paths' => '[]',
            'status' => $status,
            'resolution' => $status === 'resolved' ? 'Sin incumplimiento comprobado' : null,
            'resolved_by' => $status === 'resolved' ? $world->adminId : null,
            'resolved_at' => $status === 'resolved' ? $at : null,
            'created_at' => $at,
            'updated_at' => $at,
        ]);

        return $id;
    }
}
