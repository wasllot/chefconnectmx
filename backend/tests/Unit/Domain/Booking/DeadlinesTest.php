<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\Deadlines;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\AssertsInstants;
use Tests\Unit\Domain\Support\DomainBuilders as B;

final class DeadlinesTest extends TestCase
{
    use AssertsInstants;

    private BusinessRules $rules;

    protected function setUp(): void
    {
        $this->rules = BusinessRules::defaults();
    }

    // ---- plazos de respuesta y de pago ----

    #[Test]
    public function da_24_horas_cuando_el_evento_esta_a_72_horas_o_mas(): void
    {
        $this->assertSame(24, Deadlines::responseWindowHours(B::now(), B::hoursFromNow(72), $this->rules));
        $this->assertSame(24, Deadlines::responseWindowHours(B::now(), B::hoursFromNow(24 * 30), $this->rules));
    }

    #[Test]
    public function da_6_horas_cuando_el_evento_esta_a_menos_de_72_horas(): void
    {
        $this->assertSame(6, Deadlines::responseWindowHours(B::now(), B::hoursFromNow(71.9), $this->rules));
        $this->assertSame(6, Deadlines::responseWindowHours(B::now(), B::hoursFromNow(48), $this->rules));
    }

    #[Test]
    public function calcula_la_fecha_limite_de_aceptacion(): void
    {
        $this->assertInstant(B::hoursFromNow(24), Deadlines::acceptanceDeadline(B::now(), B::hoursFromNow(100), $this->rules));
        $this->assertInstant(B::hoursFromNow(6), Deadlines::acceptanceDeadline(B::now(), B::hoursFromNow(60), $this->rules));
    }

    #[Test]
    public function el_plazo_de_pago_se_mide_desde_la_aceptacion_no_desde_la_solicitud(): void
    {
        $acceptedAt = B::hoursFromNow(20);
        // A la solicitud faltaban 80 h (plazo normal), pero a la aceptación faltan 60 h (urgente).
        $startsAt = B::hoursFromNow(80);

        $this->assertInstant(B::hoursFromNow(26), Deadlines::paymentDeadline($acceptedAt, $startsAt, $this->rules));
    }

    // ---- anticipación mínima ----

    #[Test]
    public function permite_exactamente_48_horas(): void
    {
        $this->assertTrue(Deadlines::validateLeadTime(B::now(), B::hoursFromNow(48), $this->rules)->isOk());
    }

    #[Test]
    public function rechaza_menos_de_48_horas(): void
    {
        $result = Deadlines::validateLeadTime(B::now(), B::hoursFromNow(47.99), $this->rules);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::LeadTimeTooShort, $result->error()->errorCode);
        $this->assertSame(48, $result->error()->details['minimumHours']);
        $this->assertSame(47.99, $result->error()->details['leadHours']);
    }

    #[Test]
    public function la_anticipacion_minima_es_configurable(): void
    {
        $rules = BusinessRules::fromOverrides(['minLeadTimeHours' => 24]);

        $this->assertTrue(Deadlines::validateLeadTime(B::now(), B::hoursFromNow(30), $rules)->isOk());
    }

    // ---- reserva no reembolsable ----

    #[Test]
    public function se_marca_no_reembolsable_cuando_faltan_7_dias_o_menos_al_cobrar(): void
    {
        $this->assertTrue(Deadlines::isNonRefundable(B::now(), B::hoursFromNow(24 * 7), $this->rules));
        $this->assertTrue(Deadlines::isNonRefundable(B::now(), B::hoursFromNow(24 * 3), $this->rules));
    }

    #[Test]
    public function no_se_marca_no_reembolsable_con_mas_de_7_dias(): void
    {
        $this->assertFalse(Deadlines::isNonRefundable(B::now(), B::hoursFromNow(24 * 7 + 1), $this->rules));
    }

    // ---- liquidación al aliado ----

    #[Test]
    public function la_liquidacion_vence_48_horas_despues_de_terminar_el_servicio(): void
    {
        $this->assertInstant(B::hoursFromNow(48), Deadlines::payoutDueAt(B::now(), $this->rules));
    }
}
