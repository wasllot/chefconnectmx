<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\ReminderSchedule;
use App\Domain\Rules\BusinessRules;
use App\Domain\Rules\OperationsRules;
use App\Domain\Shared\InvariantError;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\DomainBuilders as B;

/** Tramos de recordatorio (A-04): el vigente es el menor ya alcanzado; los pasados no se mandan atrasados. */
final class ReminderScheduleTest extends TestCase
{
    private const TRANCHES = [168, 48, 24, 3];

    #[Test]
    public function elige_el_menor_tramo_ya_alcanzado(): void
    {
        $startsAt = B::daysFromNow(30);
        $at = static fn (float $hoursBefore) => B::hoursFromNow(-$hoursBefore, $startsAt);

        $this->assertNull(ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(169)));
        $this->assertSame(168, ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(168)));
        $this->assertSame(168, ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(100)));
        $this->assertSame(48, ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(47.5)));
        $this->assertSame(24, ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(20)));
        $this->assertSame(3, ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(2.9)));
        $this->assertSame(3, ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(0.01)));
        $this->assertNull(ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(0)));
        $this->assertNull(ReminderSchedule::currentTranche(self::TRANCHES, $startsAt, $at(-1)));
    }

    #[Test]
    public function no_depende_del_orden_de_los_tramos(): void
    {
        $startsAt = B::daysFromNow(2);

        $this->assertSame(48, ReminderSchedule::currentTranche([3, 168, 24, 48], $startsAt, B::now()));
        $this->assertSame(168, ReminderSchedule::longest([3, 168, 24, 48]));
        $this->assertSame(0, ReminderSchedule::longest([]));
    }

    #[Test]
    public function los_tramos_por_omision_son_7_dias_48_24_y_3_horas_y_se_configuran(): void
    {
        $this->assertSame([168, 48, 24, 3], BusinessRules::defaults()->operations->reminderHours);
        $this->assertSame(24, BusinessRules::defaults()->operations->attendanceReminderHours);

        $custom = BusinessRules::create(operations: ['reminderHours' => [2, 72, 72, 12]]);
        $this->assertSame([72, 12, 2], $custom->operations->reminderHours);
    }

    #[Test]
    public function rechaza_tramos_vacios_o_no_positivos(): void
    {
        $this->expectException(InvariantError::class);
        new OperationsRules(reminderHours: [24, 0]);
    }

    #[Test]
    public function rechaza_una_lista_de_tramos_mal_formada_en_la_configuracion(): void
    {
        $this->expectException(InvariantError::class);
        BusinessRules::fromOverrides(['operations' => ['reminderHours' => ['24']]]);
    }
}
