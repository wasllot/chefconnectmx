<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\Csv\Csv;
use App\Application\UseCases\Panels\Admin\AdminTableCsv;

/** Estado de cuenta del aliado en CSV (una fila por reserva pagada). Sin BOM: lo antepone quien responde el archivo. */
final class AllyEarningsCsv
{
    public static function of(AllyEarnings $earnings): string
    {
        $rows = [['folio', 'fecha_servicio', 'paquete', 'invitados', 'total_mxn', 'comision_mxn', 'neto_mxn', 'estado_pago',
            'fecha_estimada_pago', 'fecha_pago']];
        foreach ($earnings->items as $item) {
            $booking = $item->booking;
            $rows[] = [
                $booking->folio,
                AdminTableCsv::date($booking->startsAt),
                $booking->packageName->es,
                $booking->guests,
                AdminTableCsv::pesos($booking->total),
                AdminTableCsv::pesos($booking->commission),
                AdminTableCsv::pesos($booking->allyPayout),
                $item->payoutStatus->value,
                AdminTableCsv::date($item->estimatedPayoutAt),
                AdminTableCsv::date($booking->payoutPaidAt),
            ];
        }

        return Csv::toCsv($rows);
    }
}
