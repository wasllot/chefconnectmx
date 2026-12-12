<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Shared\GatewayFeeBearer;
use App\Domain\Shared\Money;
use JsonSerializable;

/**
 * Cancelación pagada: cuánto se devuelve, cuánto se retiene y cómo se reparte lo retenido.
 * Contabilidad: `refund + allyPayout + commission = total − gatewayFee` (ver `CancellationPolicy`).
 *
 * Se guarda en `bookings.cancellation` como JSON con `toArray()` y se rehidrata con `fromArray()`
 * (mismas claves que el mapeador TS: `refundCents`, `retainedCents`…).
 */
final readonly class RefundOutcome implements CancellationOutcome, JsonSerializable
{
    public function __construct(
        public CancelledBy $party,
        public RefundTier $tier,
        /** Lo que se devuelve al comensal (ya sin la comisión de la pasarela si cancela él). */
        public Money $refund,
        /** Parte del total pagado que no se devuelve (antes de comisión). */
        public Money $retained,
        /** Comisión de ChefConnectMX sobre lo retenido. */
        public Money $commission,
        /** Lo que recibe el aliado: lo retenido menos la comisión. */
        public Money $allyPayout,
        /** Cargo al aliado a descontar de pagos futuros (comisión de la pasarela si él cancela). */
        public Money $allyCharge,
        public GatewayFeeBearer $gatewayFeeBearer,
        /** Si cancela el aliado, el comensal puede elegir un aliado alternativo en lugar del reembolso. */
        public bool $offerAlternativeAlly,
    ) {}

    public function kind(): OutcomeKind
    {
        return OutcomeKind::Refund;
    }

    /**
     * @return array{party: string, tier: string, refundCents: int, retainedCents: int, commissionCents: int, allyPayoutCents: int, allyChargeCents: int, gatewayFeeBearer: string, offerAlternativeAlly: bool}
     */
    public function toArray(): array
    {
        return [
            'party' => $this->party->value,
            'tier' => $this->tier->value,
            'refundCents' => $this->refund->cents,
            'retainedCents' => $this->retained->cents,
            'commissionCents' => $this->commission->cents,
            'allyPayoutCents' => $this->allyPayout->cents,
            'allyChargeCents' => $this->allyCharge->cents,
            'gatewayFeeBearer' => $this->gatewayFeeBearer->value,
            'offerAlternativeAlly' => $this->offerAlternativeAlly,
        ];
    }

    /**
     * Reconstruye el resultado desde el JSON persistido. Lanza `ValueError`/`TypeError` si el dato está corrupto.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            party: CancelledBy::from(self::string($data, 'party')),
            tier: RefundTier::from(self::string($data, 'tier')),
            refund: Money::fromCents(self::int($data, 'refundCents')),
            retained: Money::fromCents(self::int($data, 'retainedCents')),
            commission: Money::fromCents(self::int($data, 'commissionCents')),
            allyPayout: Money::fromCents(self::int($data, 'allyPayoutCents')),
            allyCharge: Money::fromCents(self::int($data, 'allyChargeCents')),
            gatewayFeeBearer: GatewayFeeBearer::from(self::string($data, 'gatewayFeeBearer')),
            offerAlternativeAlly: self::bool($data, 'offerAlternativeAlly'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function string(array $data, string $key): string
    {
        $value = $data[$key] ?? null;
        if (! is_string($value)) {
            throw new \TypeError("cancellation.{$key} debe ser texto");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function int(array $data, string $key): int
    {
        $value = $data[$key] ?? null;
        if (! is_int($value)) {
            throw new \TypeError("cancellation.{$key} debe ser un entero");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function bool(array $data, string $key): bool
    {
        $value = $data[$key] ?? null;
        if (! is_bool($value)) {
            throw new \TypeError("cancellation.{$key} debe ser booleano");
        }

        return $value;
    }
}
