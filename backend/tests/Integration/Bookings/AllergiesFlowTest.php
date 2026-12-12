<?php

declare(strict_types=1);

namespace Tests\Integration\Bookings;

use App\Application\UseCases\Bookings\AcceptBookingRequest;
use App\Application\UseCases\Bookings\AcceptBookingRequestInput;
use App\Application\UseCases\Bookings\SubmitBookingRequest;
use App\Domain\Booking\Allergen;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Booking\BookingStatus;
use Illuminate\Support\Facades\DB;

/** P-05: la solicitud con alergias estructuradas y la confirmación expresa del aliado al aceptar. */
final class AllergiesFlowTest extends BookingTestCase
{
    /** @return array<string, mixed> */
    private static function severePeanut(): array
    {
        return [
            'allergens' => [Allergen::Peanut],
            'allergySeverity' => AllergySeverity::Severe,
            'dietaryRestrictions' => 'Anafilaxia al cacahuate: traigo epinefrina',
            'healthConsent' => true,
        ];
    }

    public function test_guarda_los_alergenos_y_la_gravedad_y_los_trata_como_dato_de_salud(): void
    {
        $created = $this->submit(self::severePeanut());

        $props = $this->booking($created->bookingId)->props;
        $this->assertSame([Allergen::Peanut], $props->allergens);
        $this->assertSame(AllergySeverity::Severe, $props->allergySeverity);
        $this->assertTrue($props->hasHealthRestrictions);
        $this->assertNotNull($props->sensitiveDataConsentAt);
        $this->assertNull($props->allergiesConfirmedAt);

        $row = DB::table('bookings')->where('id', $created->bookingId)->first();
        $this->assertNotNull($row);
        $this->assertSame(['peanut'], json_decode((string) $row->allergens, true));
        $this->assertSame('severe', $row->allergy_severity);
    }

    public function test_sin_consentimiento_de_salud_no_se_aceptan_alergenos(): void
    {
        $result = $this->make(SubmitBookingRequest::class)->execute($this->validRequest([...self::severePeanut(), 'healthConsent' => false]));

        $this->assertSame('health_consent_required', self::code($result));
    }

    public function test_alergias_incoherentes_se_rechazan_con_su_codigo(): void
    {
        $noSeverity = $this->make(SubmitBookingRequest::class)->execute($this->validRequest([
            'allergens' => [Allergen::Egg], 'allergySeverity' => AllergySeverity::None, 'healthConsent' => true,
        ]));
        $otherWithoutText = $this->make(SubmitBookingRequest::class)->execute($this->validRequest([
            'allergens' => [Allergen::Other], 'allergySeverity' => AllergySeverity::Mild, 'healthConsent' => true,
        ]));

        $this->assertSame('allergy_details_invalid', self::code($noSeverity));
        $this->assertSame('allergy_details_invalid', self::code($otherWithoutText));
    }

    public function test_aceptar_sin_confirmar_las_alergias_no_cambia_nada_ni_genera_cobro(): void
    {
        $created = $this->submit(self::severePeanut());

        $result = $this->make(AcceptBookingRequest::class)->execute(new AcceptBookingRequestInput($created->bookingId, $this->world->actors['ally']));

        $this->assertSame('allergies_not_confirmed', self::code($result));
        $this->assertSame(['allergens' => ['peanut'], 'allergySeverity' => 'severe'], $result->error()->details);
        $this->assertSame(BookingStatus::Requested, $this->booking($created->bookingId)->status());
        $this->assertSame([], $this->fakes->gateway->checkouts);
        $this->assertNotContains('requestAccepted', $this->fakes->notifier->types());
    }

    public function test_al_confirmar_las_alergias_se_acepta_y_queda_registrada_la_confirmacion(): void
    {
        $created = $this->submit(self::severePeanut());
        $this->clock->advanceHours(2);

        $result = $this->make(AcceptBookingRequest::class)->execute(
            new AcceptBookingRequestInput($created->bookingId, $this->world->actors['ally'], allergiesConfirmed: true),
        );

        $this->assertSame('ok', self::code($result));
        $props = $this->booking($created->bookingId)->props;
        $this->assertSame(BookingStatus::Accepted, $props->status);
        $this->assertEquals($this->clock->now(), $props->allergiesConfirmedAt);
        $this->assertCount(1, $this->fakes->gateway->checkouts);
    }

    public function test_sin_alergias_se_acepta_como_siempre(): void
    {
        $created = $this->submitAndAccept();

        $this->assertNull($this->booking($created->bookingId)->props->allergiesConfirmedAt);
    }
}
