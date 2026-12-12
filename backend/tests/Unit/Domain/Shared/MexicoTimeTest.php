<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Shared;

use App\Domain\Shared\MexicoTime;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\AssertsInstants;
use Tests\Unit\Domain\Support\DomainBuilders;

final class MexicoTimeTest extends TestCase
{
    use AssertsInstants;

    #[Test]
    public function canario_la_base_de_zonas_horarias_no_aplica_horario_de_verano(): void
    {
        // México eliminó el horario de verano en 2022: si el servidor tuviera una base de zonas anterior,
        // en verano daría UTC−5 y la disponibilidad de los aliados se correría una hora.
        $zone = new DateTimeZone(MexicoTime::TIME_ZONE);

        foreach (['2027-01-15T12:00:00Z', '2027-07-15T12:00:00Z', '2030-04-10T12:00:00Z'] as $instant) {
            $this->assertSame(
                MexicoTime::UTC_OFFSET_MINUTES * 60,
                $zone->getOffset(new DateTimeImmutable($instant)),
                "Desfase inesperado en {$instant}: actualiza la base de zonas horarias de PHP (timezonedb)",
            );
        }
    }

    #[Test]
    public function suma_horas_dias_y_minutos_en_utc_incluso_fraccionarios(): void
    {
        $now = DomainBuilders::now();

        $this->assertSame('2027-01-11T18:00:00+00:00', MexicoTime::addHours($now, 24)->format('c'));
        $this->assertSame('2027-01-11T18:00:36.000000', MexicoTime::addHours($now, 24.01)->format('Y-m-d\TH:i:s.u'));
        $this->assertSame('2027-01-17T18:00:00+00:00', MexicoTime::addDays($now, 7)->format('c'));
        $this->assertSame('2027-01-10T20:30:00+00:00', MexicoTime::addMinutes($now, 150)->format('c'));
        $this->assertSame('2027-01-10T17:59:59.999000', MexicoTime::addMilliseconds($now, -1)->format('Y-m-d\TH:i:s.u'));
        $this->assertSame('UTC', MexicoTime::addHours($now, 1)->getTimezone()->getName());
    }

    #[Test]
    public function hours_between_y_days_between_son_fraccionarios_y_negativos_si_ya_paso(): void
    {
        $now = DomainBuilders::now();

        $this->assertSame(48.0, MexicoTime::hoursBetween($now, MexicoTime::addHours($now, 48)));
        $this->assertSame(71.9, MexicoTime::hoursBetween($now, MexicoTime::addHours($now, 71.9)));
        $this->assertSame(-4.0, MexicoTime::hoursBetween($now, MexicoTime::addHours($now, -4)));
        $this->assertSame(7.0, MexicoTime::daysBetween($now, MexicoTime::addDays($now, 7)));
        $this->assertSame(0.5, MexicoTime::daysBetween($now, MexicoTime::addHours($now, 12)));
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function monthAdditions(): array
    {
        return [
            'seis meses' => ['2027-01-10T18:00:00Z', 6, '2027-07-10T18:00:00+00:00'],
            'ajusta al último día del mes (31 de agosto + 6)' => ['2027-08-31T10:00:00Z', 6, '2028-02-29T10:00:00+00:00'],
            'año no bisiesto' => ['2027-08-31T10:00:00Z', 6 + 12, '2029-02-28T10:00:00+00:00'],
            'cruza de año' => ['2027-11-15T00:00:00Z', 3, '2028-02-15T00:00:00+00:00'],
            'meses negativos' => ['2027-03-31T00:00:00Z', -1, '2027-02-28T00:00:00+00:00'],
            'cero meses' => ['2027-05-05T05:05:05Z', 0, '2027-05-05T05:05:05+00:00'],
        ];
    }

    #[Test]
    #[DataProvider('monthAdditions')]
    public function suma_meses_de_calendario_en_utc(string $start, int $months, string $expected): void
    {
        $this->assertSame($expected, MexicoTime::addMonths(new DateTimeImmutable($start), $months)->format('c'));
    }

    #[Test]
    public function convierte_un_instante_a_fecha_y_hora_locales(): void
    {
        // Domingo 10 de enero de 2027, 12:00 hora de México (UTC−6)
        $local = MexicoTime::toLocalDateTime(DomainBuilders::now());
        $this->assertSame('2027-01-10', $local->date);
        $this->assertSame(7, $local->isoWeekday);
        $this->assertSame(12 * 60, $local->minutesOfDay);

        // 02:30 UTC del lunes 11 sigue siendo domingo 20:30 en México
        $late = MexicoTime::toLocalDateTime(new DateTimeImmutable('2027-01-11T02:30:00Z'));
        $this->assertSame('2027-01-10', $late->date);
        $this->assertSame(7, $late->isoWeekday);
        $this->assertSame(20 * 60 + 30, $late->minutesOfDay);

        // Sábado 20 de febrero de 2027
        $this->assertSame(6, MexicoTime::toLocalDateTime(new DateTimeImmutable('2027-02-20T19:00:00Z'))->isoWeekday);
    }

    #[Test]
    public function convierte_fecha_y_hora_locales_a_un_instante_utc(): void
    {
        $instant = MexicoTime::fromLocalDateTime('2027-02-20', '19:00');

        $this->assertInstant(new DateTimeImmutable('2027-02-21T01:00:00Z'), $instant);
        $this->assertNotNull($instant);
        $this->assertSame('UTC', $instant->getTimezone()->getName());
        $this->assertInstant(new DateTimeImmutable('2027-01-01T06:00:00Z'), MexicoTime::fromLocalDateTime('2027-01-01', '00:00'));
        $this->assertInstant(new DateTimeImmutable('2027-01-02T05:59:00Z'), MexicoTime::fromLocalDateTime('2027-01-01', '23:59'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidLocalDateTimes(): array
    {
        return [
            'fecha inexistente' => ['2027-02-31', '10:00'],
            'mes 13' => ['2027-13-01', '10:00'],
            'día 0' => ['2027-01-00', '10:00'],
            'hora 24' => ['2027-01-01', '24:00'],
            'minuto 60' => ['2027-01-01', '10:60'],
            'formato de fecha' => ['27-01-01', '10:00'],
            'formato de hora' => ['2027-01-01', '9:00'],
            'hora con segundos' => ['2027-01-01', '10:00:00'],
            'basura' => ['hoy', 'ahora'],
            'salto de línea final' => ["2027-01-01\n", '10:00'],
        ];
    }

    #[Test]
    #[DataProvider('invalidLocalDateTimes')]
    public function rechaza_fechas_y_horas_locales_invalidas(string $date, string $time): void
    {
        $this->assertNull(MexicoTime::fromLocalDateTime($date, $time));
    }

    #[Test]
    public function acepta_el_29_de_febrero_solo_en_anio_bisiesto(): void
    {
        $this->assertNotNull(MexicoTime::fromLocalDateTime('2028-02-29', '10:00'));
        $this->assertNull(MexicoTime::fromLocalDateTime('2027-02-29', '10:00'));
    }

    #[Test]
    public function inicio_de_la_semana_local_es_el_lunes_a_medianoche_hora_de_mexico(): void
    {
        // Sábado 20 de febrero de 2027 19:00 local → lunes 15 de febrero 00:00 local = 06:00 UTC
        $saturday = MexicoTime::fromLocalDateTime('2027-02-20', '19:00');
        $this->assertNotNull($saturday);
        $this->assertInstant(new DateTimeImmutable('2027-02-15T06:00:00Z'), MexicoTime::startOfLocalWeek($saturday));

        // El propio lunes a las 00:00 local es el inicio de su semana
        $monday = MexicoTime::fromLocalDateTime('2027-02-15', '00:00');
        $this->assertNotNull($monday);
        $this->assertInstant($monday, MexicoTime::startOfLocalWeek($monday));

        // El domingo pertenece a la semana que empezó el lunes anterior
        $sunday = MexicoTime::fromLocalDateTime('2027-02-21', '23:59');
        $this->assertNotNull($sunday);
        $this->assertInstant(new DateTimeImmutable('2027-02-15T06:00:00Z'), MexicoTime::startOfLocalWeek($sunday));

        // El domingo 20:00 local (02:00 UTC del lunes) aún es de la semana anterior
        $lateSunday = new DateTimeImmutable('2027-02-22T02:00:00Z');
        $this->assertInstant(new DateTimeImmutable('2027-02-15T06:00:00Z'), MexicoTime::startOfLocalWeek($lateSunday));
    }

    #[Test]
    public function convierte_entre_milisegundos_y_instantes(): void
    {
        $this->assertSame(1_798_910_400_000, MexicoTime::toMillis(new DateTimeImmutable('2027-01-02T17:20:00Z')));
        $this->assertSame('1969-12-31T23:59:58.500000', MexicoTime::fromMillis(-1500)->format('Y-m-d\TH:i:s.u'));
        $this->assertSame(0, MexicoTime::toMillis(MexicoTime::fromMillis(0)));
        $this->assertSame(1_800_000_000_123, MexicoTime::toMillis(MexicoTime::fromMillis(1_800_000_000_123)));
    }
}
