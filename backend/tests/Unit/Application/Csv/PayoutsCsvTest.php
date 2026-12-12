<?php

declare(strict_types=1);

namespace Tests\Unit\Application\Csv;

use App\Application\Csv\PayoutsCsv;
use App\Application\ReadModels\DuePayoutBooking;
use App\Application\ReadModels\DuePayoutGroup;
use App\Application\ReadModels\PayoutRow;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class PayoutsCsvTest extends TestCase
{
    /**
     * @return list<string>
     */
    private static function lines(string $csv): array
    {
        return explode("\r\n", trim($csv));
    }

    #[Test]
    public function pagos_registrados_una_fila_por_pago_en_pesos_con_dos_decimales_y_fecha_local(): void
    {
        $payout = new PayoutRow(
            id: 'p1',
            allyName: '=Mal Aliado',
            amount: Money::pesos(6396),
            paidAt: new DateTimeImmutable('2027-02-12T18:00:00Z'),
            transferReference: 'SPEI-1',
            folios: ['CCMX-A', 'CCMX-B'],
        );

        $lines = self::lines(PayoutsCsv::paid([$payout]));

        $this->assertSame('id,fecha_pago,aliado,monto_mxn,referencia_transferencia,folios', $lines[0]);
        $this->assertSame("p1,2027-02-12,'=Mal Aliado,6396.00,SPEI-1,CCMX-A CCMX-B", $lines[1]);
        $this->assertCount(2, $lines);
    }

    #[Test]
    public function la_fecha_de_pago_es_la_local_de_mexico(): void
    {
        // 03:00 UTC del 13 de febrero sigue siendo 12 de febrero 21:00 en México
        $payout = new PayoutRow('p1', 'Ana', Money::pesos(1), new DateTimeImmutable('2027-02-13T03:00:00Z'), 'R', []);

        $this->assertSame('p1,2027-02-12,Ana,1.00,R,', self::lines(PayoutsCsv::paid([$payout]))[1]);
    }

    #[Test]
    public function pagos_pendientes_bruto_cargos_y_neto_estimado_nunca_negativo(): void
    {
        $csv = PayoutsCsv::due([
            new DuePayoutGroup(
                allyId: 'a1',
                allyName: 'Ana',
                clabe: '002010077777777771',
                gross: Money::pesos(1000),
                pendingCharges: Money::pesos(1500),
                bookings: [new DuePayoutBooking('b1', 'CCMX-1', new DateTimeImmutable, Money::pesos(1000))],
            ),
        ]);

        $lines = self::lines($csv);
        $this->assertSame('aliado,clabe,reservas,bruto_mxn,cargos_pendientes_mxn,neto_estimado_mxn,folios', $lines[0]);
        $this->assertSame('Ana,002010077777777771,1,1000.00,1500.00,0.00,CCMX-1', $lines[1]);
    }

    #[Test]
    public function pagos_pendientes_neto_positivo_varias_reservas_y_sin_clabe(): void
    {
        $csv = PayoutsCsv::due([
            new DuePayoutGroup(
                allyId: 'a1',
                allyName: 'Luis',
                clabe: null,
                gross: Money::pesos(6396),
                pendingCharges: Money::fromCents(20_050),
                bookings: [
                    new DuePayoutBooking('b1', 'CCMX-1', new DateTimeImmutable('2027-02-10T18:00:00Z'), Money::pesos(3000)),
                    new DuePayoutBooking('b2', 'CCMX-2', new DateTimeImmutable('2027-02-11T18:00:00Z'), Money::pesos(3396)),
                ],
            ),
        ]);

        $this->assertSame('Luis,,2,6396.00,200.50,6195.50,CCMX-1 CCMX-2', self::lines($csv)[1]);
    }

    #[Test]
    public function sin_datos_solo_hay_encabezado(): void
    {
        $this->assertCount(1, self::lines(PayoutsCsv::paid([])));
        $this->assertCount(1, self::lines(PayoutsCsv::due([])));
        $this->assertStringEndsWith("\r\n", PayoutsCsv::paid([]));
    }
}
