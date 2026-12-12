<?php

declare(strict_types=1);

namespace Tests\Unit\Application\UseCases\Support;

use App\Application\UseCases\Support\BestEffort;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Unit\Application\Support\RecordingLogger;

final class BestEffortTest extends TestCase
{
    #[Test]
    public function ejecuta_el_trabajo_y_no_registra_nada_si_sale_bien(): void
    {
        $logger = new RecordingLogger;
        $ran = 0;

        BestEffort::run($logger, 'solicitud recibida', function () use (&$ran): void {
            $ran++;
        });

        $this->assertSame(1, $ran);
        $this->assertSame([], $logger->records);
    }

    #[Test]
    public function si_el_trabajo_lanza_lo_registra_y_no_relanza(): void
    {
        $logger = new RecordingLogger;

        BestEffort::run($logger, 'pago confirmado', static function (): void {
            throw new RuntimeException('SMTP caído');
        });

        $this->assertCount(1, $logger->records);
        $this->assertSame('error', $logger->records[0]['level']);
        $this->assertSame('No se pudo enviar el aviso "pago confirmado"', $logger->records[0]['message']);
        $this->assertSame(['error' => 'SMTP caído'], $logger->records[0]['context']);
    }

    #[Test]
    public function atrapa_cualquier_throwable_incluidos_los_errores_de_php(): void
    {
        $logger = new RecordingLogger;

        BestEffort::run($logger, 'x', static function (): void {
            intdiv(1, 0);
        });

        $this->assertCount(1, $logger->records);
    }
}
