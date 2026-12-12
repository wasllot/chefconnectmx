<?php

declare(strict_types=1);

namespace Tests\Integration\Panels;

use App\Application\ReadModels\Panels\AdminTable;
use App\Application\ReadModels\Panels\CohortBooking;
use App\Application\ReadModels\Panels\DateRange;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\UseCases\Panels\Admin\AdminTableCsv;
use App\Application\UseCases\Panels\Admin\Granularity;
use App\Application\UseCases\Panels\Ally\ListAllyReviews;
use App\Application\UseCases\Panels\CohortMetrics;
use App\Domain\Ally\AllyType;
use App\Domain\Booking\BookingStatus;
use App\Domain\Shared\Money;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

/** Cálculos puros de los paneles: periodos locales, cubetas de las series, cohortes y formato del CSV (sin base de datos). */
final class PanelCalculationsTest extends TestCase
{
    private static function at(string $iso): DateTimeImmutable
    {
        return new DateTimeImmutable($iso, new DateTimeZone('UTC'));
    }

    public function test_un_periodo_local_va_de_la_medianoche_de_mexico_a_la_siguiente(): void
    {
        $range = DateRange::fromLocalDates('2027-01-01', '2027-01-31')->value();

        $this->assertSame('2027-01-01T06:00:00+00:00', $range->start->format(DATE_ATOM));
        $this->assertSame('2027-02-01T06:00:00+00:00', $range->end->format(DATE_ATOM));
        $this->assertSame(31, $range->days());
        $this->assertSame(['2026-12-01', '2026-12-31'], [$range->previous()->from, $range->previous()->to]);
        $this->assertTrue($range->containsDate('2027-01-31'));
        $this->assertFalse($range->containsDate('2027-02-01'));
    }

    public function test_un_periodo_invertido_inexistente_o_demasiado_largo_no_es_valido(): void
    {
        $this->assertSame('validation_failed', DateRange::fromLocalDates('2027-01-31', '2027-01-01')->error()->errorCode->value);
        $this->assertSame('validation_failed', DateRange::fromLocalDates('2027-02-30', '2027-03-01')->error()->errorCode->value);
        $this->assertSame('validation_failed', DateRange::fromLocalDates('2025-01-01', '2027-01-02')->error()->errorCode->value);
        $this->assertTrue(DateRange::fromLocalDates('2025-01-02', '2027-01-02')->isOk());
    }

    public function test_por_omision_el_periodo_termina_hoy_en_hora_local(): void
    {
        // 2027-01-11 03:00 UTC aún es el 10 de enero en México.
        $range = DateRange::resolve(null, null, self::at('2027-01-11T03:00:00Z'), 7)->value();

        $this->assertSame(['2027-01-04', '2027-01-10'], [$range->from, $range->to]);
    }

    public function test_las_cubetas_semanales_empiezan_en_lunes_y_las_mensuales_el_dia_1(): void
    {
        $range = DateRange::fromLocalDates('2027-01-01', '2027-03-02')->value();

        $this->assertSame('2026-12-28', Granularity::Week->bucketOf('2027-01-03'));
        $this->assertSame('2027-01-04', Granularity::Week->bucketOf('2027-01-04'));
        $this->assertSame('2027-02-01', Granularity::Month->bucketOf('2027-02-28'));
        $this->assertSame(['2027-01-01', '2027-02-01', '2027-03-01'], Granularity::Month->bucketsOf($range));
        $this->assertCount(61, Granularity::Day->bucketsOf($range));
        $this->assertSame('2026-12-28', Granularity::Week->bucketsOf($range)[0]);
        $this->assertSame('2027-03-01', Granularity::Week->bucketsOf($range)[9]);
    }

    public function test_la_cohorte_calcula_aceptacion_respuesta_y_motivos(): void
    {
        $created = self::at('2027-01-10T18:00:00Z');
        $booking = static fn (BookingStatus $status, ?string $accepted = null, ?string $updated = null, ?string $reason = null, ?string $cancelledBy = null): CohortBooking => new CohortBooking(
            status: $status,
            createdAt: $created,
            acceptedAt: $accepted === null ? null : self::at($accepted),
            paidAt: null,
            completedAt: null,
            updatedAt: self::at($updated ?? '2027-01-10T18:00:00Z'),
            cancelledBy: $cancelledBy,
            rejectionReason: $reason,
            zoneId: 'z',
            zoneSlug: 'sayulita',
            zoneName: 'Sayulita',
            allyType: AllyType::Chef,
            total: Money::fromCents(100),
        );

        $metrics = CohortMetrics::of([
            $booking(BookingStatus::Accepted, accepted: '2027-01-10T19:00:00Z'),
            $booking(BookingStatus::Rejected, updated: '2027-01-10T18:30:00Z', reason: 'location: muy lejos'),
            $booking(BookingStatus::Rejected, updated: '2027-01-10T18:30:00Z', reason: 'inventado: algo'),
            $booking(BookingStatus::Expired),
            // Vencida después de aceptarse (no pagó): no cuenta como "no respondió".
            $booking(BookingStatus::Expired, accepted: '2027-01-10T20:00:00Z'),
            $booking(BookingStatus::Cancelled, accepted: '2027-01-10T18:00:00Z', cancelledBy: 'ally'),
        ]);

        $this->assertSame(6, $metrics->requests);
        $this->assertSame(3, $metrics->accepted);
        $this->assertSame(2, $metrics->rejected);
        $this->assertSame(2, $metrics->expired);
        $this->assertSame(1, $metrics->cancelledByAlly);
        // 3 aceptadas ÷ (3 + 2 rechazadas + 1 vencida sin aceptar).
        $this->assertSame(0.5, $metrics->acceptanceRate);
        // (60 + 120 + 0 + 30 + 30) / 5
        $this->assertSame(48.0, $metrics->avgResponseMinutes);
        $this->assertSame(['location' => 1, 'other' => 1], $metrics->rejectionReasons);
        $this->assertNull(CohortMetrics::of([])->acceptanceRate);
        $this->assertNull(CohortMetrics::of([])->avgResponseMinutes);
    }

    public function test_el_autor_de_una_resena_se_abrevia(): void
    {
        $this->assertSame('Valeria M.', ListAllyReviews::shortName('Valeria Moreno'));
        $this->assertSame('Ángel Á.', ListAllyReviews::shortName('  Ángel   álvarez Díaz '));
        $this->assertSame('Cher', ListAllyReviews::shortName('Cher'));
    }

    public function test_el_csv_escribe_pesos_con_enteros_y_fechas_locales(): void
    {
        $this->assertSame('6396.00', AdminTableCsv::pesos(Money::fromCents(639_600)));
        $this->assertSame('-0.05', AdminTableCsv::pesos(Money::fromCents(-5)));
        $this->assertSame('2027-01-10 12:00', AdminTableCsv::date(self::at('2027-01-10T18:00:00Z')));
        $this->assertSame('', AdminTableCsv::date(null));
    }

    public function test_cada_tabla_ordena_por_su_clave_permitida(): void
    {
        $this->assertSame(['createdAt', true], AdminTable::Bookings->orderOf(new PageRequest));
        $this->assertSame(['name', false], AdminTable::Allies->orderOf(new PageRequest));
        $this->assertSame(['total', false], AdminTable::Bookings->orderOf(new PageRequest(sort: 'total', descending: false)));
        $this->assertSame(['createdAt', true], AdminTable::Audit->orderOf(new PageRequest(sort: 'hackeo')));
        $this->assertSame(10_000, (new PageRequest(page: 3, perPage: 10))->forExport()->perPage);
        $this->assertSame(20, (new PageRequest(page: 3, perPage: 10))->offset());
    }
}
