<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\UseCases\Bookings\AllyAvailability;
use App\Application\UseCases\Bookings\GetAllyAvailability;
use App\Application\UseCases\Bookings\GetAllyAvailabilityInput;
use App\Domain\Catalog\HeldEvent;
use App\Domain\Shared\MexicoTime;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;

/** Disponibilidad pública para el formulario de reserva: ventanas, bloqueos, horarios ocupados y semanas llenas. */
final class AllyAvailabilityTest extends BookingTestCase
{
    /** @return Result<AllyAvailability> */
    private function availability(?string $from = null, ?string $to = null, ?string $allyId = null): Result
    {
        return $this->make(GetAllyAvailability::class)->execute(new GetAllyAvailabilityInput($allyId ?? $this->world->allyId, $from, $to));
    }

    public function test_por_omision_muestra_de_hoy_a_60_dias_con_el_horario_y_la_anticipacion_minima(): void
    {
        DB::table('availability_blocks')->insert([
            ['ally_id' => $this->world->allyId, 'blocked_on' => '2027-01-20', 'reason' => null],
            ['ally_id' => $this->world->allyId, 'blocked_on' => '2027-06-01', 'reason' => null],
        ]);

        $value = $this->availability()->unwrap();

        $this->assertSame('2027-01-10', $value->from);
        $this->assertSame('2027-03-11', $value->to);
        $this->assertEquals(MexicoTime::addHours($this->clock->now(), 48), $value->earliestStartsAt);
        $this->assertSame(5, $value->maxEventsPerWeek);
        $this->assertCount(7, $value->windows);
        $this->assertSame(['2027-01-20'], $value->blockedDates, 'solo las fechas bloqueadas del periodo');
        $this->assertSame([], $value->busy);
        $this->assertSame([], $value->fullWeeks);
    }

    public function test_muestra_los_horarios_ocupados_sin_datos_personales_y_las_semanas_llenas(): void
    {
        $held = $this->submitAndAccept(['startsAt' => $this->localAt(10, '14:00')]);
        $this->submit(['startsAt' => $this->localAt(11, '14:00')]); // solicitada: todavía no aparta la fecha
        $startsAt = $this->booking($held->bookingId)->props->startsAt;

        $value = $this->availability()->unwrap();
        $this->assertEquals([new HeldEvent($startsAt, MexicoTime::addMinutes($startsAt, 180))], $value->busy);
        $this->assertSame([], $value->fullWeeks);

        // Con tope de 1 evento por semana, esa semana (lunes local) queda llena.
        DB::table('ally_profiles')->where('id', $this->world->allyId)->update(['max_events_per_week' => 1]);
        $monday = MexicoTime::toLocalDateTime(MexicoTime::startOfLocalWeek($startsAt))->date;
        $this->assertSame([$monday], $this->availability()->unwrap()->fullWeeks);
    }

    public function test_valida_el_periodo(): void
    {
        $this->assertSame('validation_failed', self::code($this->availability('2027-02-01', '2027-01-01')));
        $this->assertSame('validation_failed', self::code($this->availability('2027-01-10', '2027-05-01')));
        $this->assertSame('ok', self::code($this->availability('2027-01-10', '2027-04-11')));
    }

    public function test_un_aliado_que_no_se_puede_reservar_no_existe(): void
    {
        DB::table('ally_profiles')->where('id', $this->world->otherAllyId)->update(['published_at' => null]);

        $this->assertSame('not_found', self::code($this->availability(allyId: $this->world->otherAllyId)));
        $this->assertSame('not_found', self::code($this->availability(allyId: '00000000-0000-4000-9000-999999999999')));
    }
}
