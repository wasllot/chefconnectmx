<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Money;
use App\Domain\Shared\Numbers;
use App\Domain\Shared\Result;
use App\Domain\Shared\RoundingMode;

/**
 * Escalones de precio y cotización (RF-05), equivale a `pricing/price-tier.ts`.
 * Funciones puras: ninguna lee reloj, base de datos ni configuración.
 */
final class PriceTiers
{
    /**
     * Valida un conjunto de escalones:
     *  - cada escalón es coherente (1 ≤ min ≤ max, precio positivo);
     *  - no se traslapan;
     *  - cubren sin huecos todo el rango [allowedMinGuests, allowedMaxGuests] que admite el paquete,
     *    para que ningún número permitido de invitados quede sin precio.
     *
     * Devuelve los escalones ordenados por `minGuests`.
     *
     * @param  list<PriceTier>  $tiers
     * @return Result<list<PriceTier>>
     */
    public static function validate(array $tiers, int $allowedMinGuests, int $allowedMaxGuests): Result
    {
        if ($tiers === []) {
            return Result::fail(ErrorCode::PriceTiersInvalid, 'Se requiere al menos un escalón de precio');
        }
        $sorted = array_values($tiers);
        usort($sorted, static fn (PriceTier $a, PriceTier $b): int => $a->minGuests <=> $b->minGuests);

        foreach ($sorted as $tier) {
            $valid = $tier->minGuests >= 1
                && $tier->maxGuests >= $tier->minGuests
                && $tier->pricePerPerson->isPositive();
            if (! $valid) {
                return Result::fail(ErrorCode::PriceTiersInvalid, 'Escalón de precio inválido', ['tier' => $tier]);
            }
        }

        for ($i = 1; $i < count($sorted); $i++) {
            $previous = $sorted[$i - 1];
            $current = $sorted[$i];
            if ($current->minGuests <= $previous->maxGuests) {
                return Result::fail(ErrorCode::PriceTiersInvalid, 'Los escalones de precio se traslapan', [
                    'previous' => $previous,
                    'current' => $current,
                ]);
            }
            if ($current->minGuests !== $previous->maxGuests + 1) {
                return Result::fail(ErrorCode::PriceTiersInvalid, 'Hay un hueco entre escalones de precio', [
                    'previous' => $previous,
                    'current' => $current,
                ]);
            }
        }

        $first = $sorted[0];
        $last = $sorted[count($sorted) - 1];
        if ($first->minGuests > $allowedMinGuests || $last->maxGuests < $allowedMaxGuests) {
            return Result::fail(ErrorCode::PriceTiersInvalid, 'Los escalones no cubren todo el rango de comensales', [
                'allowedRange' => ['minGuests' => $allowedMinGuests, 'maxGuests' => $allowedMaxGuests],
            ]);
        }

        return Result::ok($sorted);
    }

    /**
     * Precio por persona vigente para `$guests` invitados.
     *
     * @param  list<PriceTier>  $tiers
     * @return Result<Money>
     */
    public static function pricePerPersonFor(array $tiers, int $guests): Result
    {
        foreach ($tiers as $tier) {
            if ($guests >= $tier->minGuests && $guests <= $tier->maxGuests) {
                return Result::ok($tier->pricePerPerson);
            }
        }

        return Result::fail(ErrorCode::PriceTierNotFound, 'No hay precio para ese número de invitados', ['guests' => $guests]);
    }

    /**
     * Cotización calculada siempre en el servidor (regla de seguridad no negociable) (`calculateQuote` del TS).
     * El aliado recibe exactamente `total − comisión`, así que nunca se pierden centavos.
     *
     * @param  list<PriceTier>  $tiers
     * @return Result<Quote>
     */
    public static function quote(array $tiers, int|float $guests, BusinessRules $rules): Result
    {
        $count = Numbers::integerOrNull($guests);
        if ($count === null || $count < 1) {
            return Result::fail(ErrorCode::GuestsOutOfRange, 'Número de invitados inválido', ['guests' => $guests]);
        }
        $price = self::pricePerPersonFor($tiers, $count);
        if ($price->isErr()) {
            return $price;
        }

        $pricePerPerson = $price->value();
        $total = $pricePerPerson->times($count);
        $split = self::splitCommission($total, $rules->commissionBps);

        return Result::ok(new Quote($count, $pricePerPerson, $total, $split->commission, $split->allyPayout));
    }

    /**
     * Reparte un monto entre comisión y pago al aliado (también para montos retenidos en cancelaciones).
     * La comisión se redondea al centavo más cercano (mitad hacia arriba) y el aliado recibe el resto.
     */
    public static function splitCommission(Money $amount, int $commissionBps): CommissionSplit
    {
        $commission = $amount->percentage($commissionBps, RoundingMode::Round);

        return new CommissionSplit($commission, $amount->subtract($commission));
    }

    /**
     * Rango "desde $X hasta $Y" por persona (RF-01): el precio más bajo del paquete más barato y el más
     * alto del paquete más caro. `null` si no hay paquetes con precio.
     *
     * Cada elemento es la lista de escalones de un paquete, o cualquier objeto con una propiedad pública
     * `tiers` (p. ej. un `MenuPackage`).
     *
     * @param  iterable<list<PriceTier>|object{tiers: list<PriceTier>}>  $packages
     */
    public static function priceRangeOf(iterable $packages): ?PriceRange
    {
        $from = null;
        $to = null;
        foreach ($packages as $package) {
            $tiers = is_array($package) ? $package : $package->tiers;
            foreach ($tiers as $tier) {
                $from = $from === null ? $tier->pricePerPerson : $from->min($tier->pricePerPerson);
                $to = $to === null ? $tier->pricePerPerson : $to->max($tier->pricePerPerson);
            }
        }

        return $from === null || $to === null ? null : new PriceRange($from, $to);
    }
}
