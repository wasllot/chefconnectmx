<?php

declare(strict_types=1);

namespace App\Application\Csv;

use App\Application\ReadModels\DuePayoutGroup;
use App\Application\ReadModels\PayoutRow;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Money;

/** Exportaciones de pagos a aliados para contabilidad (equivale a `payoutsCsv` y `duePayoutsCsv` del TS). */
final class PayoutsCsv
{
    /**
     * Pagos ya registrados a aliados: una fila por pago, en pesos con dos decimales y fecha local de México.
     *
     * @param  list<PayoutRow>  $payouts
     */
    public static function paid(array $payouts): string
    {
        $rows = [['id', 'fecha_pago', 'aliado', 'monto_mxn', 'referencia_transferencia', 'folios']];
        foreach ($payouts as $payout) {
            $rows[] = [
                $payout->id,
                MexicoTime::toLocalDateTime($payout->paidAt)->date,
                $payout->allyName,
                self::pesos($payout->amount),
                $payout->transferReference,
                implode(' ', $payout->folios),
            ];
        }

        return Csv::toCsv($rows);
    }

    /**
     * Pagos pendientes (a 48 horas) con la CLABE de cada aliado, para preparar las transferencias.
     * El neto estimado es `bruto − cargos pendientes` y nunca es negativo.
     *
     * @param  list<DuePayoutGroup>  $groups
     */
    public static function due(array $groups): string
    {
        $rows = [['aliado', 'clabe', 'reservas', 'bruto_mxn', 'cargos_pendientes_mxn', 'neto_estimado_mxn', 'folios']];
        foreach ($groups as $group) {
            $rows[] = [
                $group->allyName,
                $group->clabe ?? '',
                count($group->bookings),
                self::pesos($group->gross),
                self::pesos($group->pendingCharges),
                self::pesos($group->gross->subtract($group->pendingCharges)->max(Money::zero())),
                implode(' ', array_map(static fn ($booking): string => $booking->folio, $group->bookings)),
            ];
        }

        return Csv::toCsv($rows);
    }

    /** Pesos con dos decimales (`6396.00`, `-0.05`) calculados con enteros, sin flotantes. */
    private static function pesos(Money $amount): string
    {
        $absolute = abs($amount->cents);

        return ($amount->isNegative() ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
