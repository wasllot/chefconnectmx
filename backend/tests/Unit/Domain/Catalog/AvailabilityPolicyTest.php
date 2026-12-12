<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Catalog;

use App\Domain\Catalog\AvailabilityPolicy;
use App\Domain\Catalog\AvailabilityProfile;
use App\Domain\Catalog\HeldEvent;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;
use LogicException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TypeError;

final class AvailabilityPolicyTest extends TestCase
{
    // 2027-02-20 es sábado (isoWeekday 6). Hora local de México = UTC−6.
    private static function at(string $date, string $time): DateTimeImmutable
    {
        return MexicoTime::fromLocalDateTime($date, $time) ?? throw new LogicException("fecha inválida {$date} {$time}");
    }

    /**
     * @param  list<WeeklyWindow>|null  $windows
     * @param  list<string>  $blockedDates
     */
    private static function profile(?array $windows = null, array $blockedDates = [], int $maxEventsPerWeek = 2): AvailabilityProfile
    {
        return new AvailabilityProfile(
            $windows ?? [
                new WeeklyWindow(5, 17 * 60, 23 * 60),
                new WeeklyWindow(6, 12 * 60, 24 * 60),
            ],
            $blockedDates,
            $maxEventsPerWeek,
        );
    }

    private static function held(string $date, string $from, string $to): HeldEvent
    {
        return new HeldEvent(self::at($date, $from), self::at($date, $to));
    }

    private static function w(int $isoWeekday, int $startMinute, int $endMinute): WeeklyWindow
    {
        return new WeeklyWindow($isoWeekday, $startMinute, $endMinute);
    }

    // ---- canHostEvent ----

    #[Test]
    public function acepta_un_evento_dentro_de_la_ventana_semanal(): void
    {
        $this->assertTrue(
            AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-20', '19:00'), self::at('2027-02-20', '22:00'), [])->isOk(),
        );
    }

    #[Test]
    public function rechaza_dias_y_horarios_fuera_de_la_ventana(): void
    {
        // Domingo: sin ventana
        $this->assertTrue(
            AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-21', '19:00'), self::at('2027-02-21', '22:00'), [])->isErr(),
        );
        // Sábado antes de las 12:00
        $this->assertTrue(
            AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-20', '10:00'), self::at('2027-02-20', '13:00'), [])->isErr(),
        );
        // Viernes que termina después de las 23:00 (cruza la medianoche)
        $this->assertTrue(
            AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-19', '21:00'), self::at('2027-02-20', '00:30'), [])->isErr(),
        );
    }

    #[Test]
    public function el_error_fuera_de_horario_y_de_medianoche_lleva_su_mensaje(): void
    {
        $outside = AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-21', '19:00'), self::at('2027-02-21', '22:00'), []);
        $this->assertSame(ErrorCode::AllyUnavailable, $outside->error()->errorCode);
        $this->assertSame('Fuera del horario de trabajo del aliado', $outside->error()->getMessage());

        $midnight = AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-19', '21:00'), self::at('2027-02-20', '00:30'), []);
        $this->assertSame('El evento no puede cruzar la medianoche', $midnight->error()->getMessage());
    }

    #[Test]
    public function admite_un_evento_que_termina_exactamente_al_cierre_de_la_ventana(): void
    {
        $this->assertTrue(
            AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-20', '21:00'), self::at('2027-02-21', '00:00'), [])->isOk(),
        );
    }

    #[Test]
    public function respeta_las_fechas_bloqueadas(): void
    {
        $blocked = self::profile(blockedDates: ['2027-02-20']);

        $result = AvailabilityPolicy::canHostEvent($blocked, self::at('2027-02-20', '19:00'), self::at('2027-02-20', '22:00'), []);

        $this->assertTrue($result->isErr());
        $this->assertSame('El aliado bloqueó esa fecha', $result->error()->getMessage());
        $this->assertSame(['date' => '2027-02-20'], $result->error()->details);
    }

    #[Test]
    public function una_fecha_apartada_o_confirmada_bloquea_ese_horario(): void
    {
        $events = [self::held('2027-02-20', '18:00', '21:00')];

        $result = AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-20', '20:00'), self::at('2027-02-20', '23:00'), $events);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::SlotTaken, $result->error()->errorCode);
    }

    #[Test]
    public function permite_eventos_pegados_uno_termina_cuando_empieza_el_otro(): void
    {
        $events = [self::held('2027-02-20', '12:00', '15:00')];

        $this->assertTrue(
            AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-20', '15:00'), self::at('2027-02-20', '18:00'), $events)->isOk(),
        );
    }

    #[Test]
    public function respeta_el_maximo_de_eventos_por_semana(): void
    {
        $events = [self::held('2027-02-19', '18:00', '21:00'), self::held('2027-02-20', '12:00', '15:00')];

        $result = AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-20', '19:00'), self::at('2027-02-20', '22:00'), $events);

        $this->assertTrue($result->isErr());
        $this->assertSame(ErrorCode::AllyUnavailable, $result->error()->errorCode);
        $this->assertSame('El aliado alcanzó su máximo de eventos esa semana', $result->error()->getMessage());
    }

    #[Test]
    public function los_eventos_de_otra_semana_no_cuentan_para_el_maximo(): void
    {
        $events = [self::held('2027-02-12', '18:00', '21:00'), self::held('2027-02-13', '12:00', '15:00')];

        $this->assertTrue(
            AvailabilityPolicy::canHostEvent(self::profile(), self::at('2027-02-20', '19:00'), self::at('2027-02-20', '22:00'), $events)->isOk(),
        );
    }

    #[Test]
    public function la_semana_empieza_el_lunes_a_medianoche_hora_local(): void
    {
        // El domingo 21 a las 23:00 local cuenta en la misma semana que el sábado 20 (semana ISO lun 15 – dom 21);
        // el lunes 22 a las 00:30 local ya es la semana siguiente.
        $profile = self::profile(
            windows: [self::w(6, 12 * 60, 24 * 60), self::w(7, 12 * 60, 24 * 60), self::w(1, 0, 24 * 60)],
            maxEventsPerWeek: 1,
        );
        $sundayEvent = [self::held('2027-02-21', '20:00', '23:00')];

        $this->assertTrue(
            AvailabilityPolicy::canHostEvent($profile, self::at('2027-02-20', '19:00'), self::at('2027-02-20', '22:00'), $sundayEvent)->isErr(),
        );
        $this->assertTrue(
            AvailabilityPolicy::canHostEvent($profile, self::at('2027-02-22', '00:30'), self::at('2027-02-22', '03:00'), $sundayEvent)->isOk(),
        );
    }

    // ---- parseTimeOfDay ----

    #[Test]
    public function parse_time_of_day_convierte_hh_mm_y_hh_mm_ss_a_minutos(): void
    {
        $this->assertSame(1050, AvailabilityPolicy::parseTimeOfDay('17:30'));
        $this->assertSame(1440, AvailabilityPolicy::parseTimeOfDay('24:00'));
        $this->assertSame(540, AvailabilityPolicy::parseTimeOfDay('09:00:00'));
    }

    #[Test]
    public function parse_time_of_day_rechaza_valores_invalidos(): void
    {
        $this->assertNull(AvailabilityPolicy::parseTimeOfDay('25:00'));
        $this->assertNull(AvailabilityPolicy::parseTimeOfDay('abc'));
        $this->assertNull(AvailabilityPolicy::parseTimeOfDay('9:00'));
        $this->assertNull(AvailabilityPolicy::parseTimeOfDay("09:00\n"));
    }

    // ---- validate ----

    #[Test]
    public function validate_acepta_un_horario_valido_lo_ordena_y_quita_fechas_repetidas(): void
    {
        $result = AvailabilityPolicy::validate(
            [self::w(6, 720, 1440), self::w(5, 1020, 1380)],
            ['2027-12-25', '2027-01-01', '2027-12-25'],
        )->unwrap();

        $this->assertSame([5, 6], array_map(static fn (WeeklyWindow $w): int => $w->isoWeekday, $result->windows));
        $this->assertSame(['2027-01-01', '2027-12-25'], $result->blockedDates);
    }

    #[Test]
    public function validate_rechaza_dias_horas_y_rangos_invalidos(): void
    {
        foreach ([
            self::w(0, 600, 700),
            self::w(8, 600, 700),
            self::w(1, 700, 600),
            self::w(1, 600, 600),
            self::w(1, -1, 600),
            self::w(1, 600, 1441),
        ] as $bad) {
            $result = AvailabilityPolicy::validate([$bad], []);

            $this->assertTrue($result->isErr(), json_encode($bad));
            $this->assertSame(ErrorCode::AvailabilityInvalid, $result->error()->errorCode);
        }
    }

    #[Test]
    public function validate_un_dia_fraccionario_ya_no_es_representable_en_php(): void
    {
        // En TS `w(1.5, …)` era un caso de prueba; en PHP el tipo `int` de WeeklyWindow lo impide (validar con la regla `integer` del FormRequest).
        $this->expectException(TypeError::class);
        new WeeklyWindow(1.5, 600, 700);
    }

    #[Test]
    public function validate_rechaza_ventanas_empalmadas_el_mismo_dia_pero_permite_pegadas_o_en_dias_distintos(): void
    {
        $this->assertTrue(AvailabilityPolicy::validate([self::w(1, 600, 800), self::w(1, 700, 900)], [])->isErr());
        $this->assertTrue(AvailabilityPolicy::validate([self::w(1, 600, 800), self::w(1, 800, 900)], [])->isOk());
        $this->assertTrue(AvailabilityPolicy::validate([self::w(1, 600, 800), self::w(2, 700, 900)], [])->isOk());
    }

    #[Test]
    public function validate_rechaza_fechas_bloqueadas_con_formato_o_calendario_invalidos(): void
    {
        $this->assertTrue(AvailabilityPolicy::validate([], ['2027-13-01'])->isErr());
        $this->assertTrue(AvailabilityPolicy::validate([], ['27-01-01'])->isErr());
        $this->assertTrue(AvailabilityPolicy::validate([], ['hoy'])->isErr());
        // Más estricto que el TS: el día debe existir en el calendario
        $result = AvailabilityPolicy::validate([], ['2027-02-31']);
        $this->assertTrue($result->isErr());
        $this->assertSame(['date' => '2027-02-31'], $result->error()->details);
        $this->assertTrue(AvailabilityPolicy::validate([], ['2028-02-29'])->isOk());
        $this->assertTrue(AvailabilityPolicy::validate([], ['2027-02-29'])->isErr());
    }

    // ---- formatTimeOfDay ----

    #[Test]
    public function format_time_of_day_es_la_inversa_de_parse_time_of_day(): void
    {
        foreach (['00:00', '09:05', '17:30', '24:00'] as $value) {
            $minutes = AvailabilityPolicy::parseTimeOfDay($value);
            $this->assertNotNull($minutes);
            $this->assertSame($value, AvailabilityPolicy::formatTimeOfDay($minutes));
        }
    }
}
