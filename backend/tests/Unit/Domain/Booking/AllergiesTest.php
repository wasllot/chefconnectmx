<?php

declare(strict_types=1);

namespace Tests\Unit\Domain\Booking;

use App\Domain\Booking\Allergen;
use App\Domain\Booking\Allergies;
use App\Domain\Booking\AllergySeverity;
use App\Domain\Booking\Booking;
use App\Domain\Booking\RequestBookingInput;
use App\Domain\Pricing\PriceTier;
use App\Domain\Pricing\PriceTiers;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Unit\Domain\Support\DomainBuilders as B;

/** Alergias estructuradas (P-05): lista cerrada, gravedad, «otro» con texto y confirmación expresa del aliado al aceptar. */
final class AllergiesTest extends TestCase
{
    #[Test]
    public function la_lista_cerrada_son_los_14_alergenos_de_declaracion_obligatoria_mas_otro(): void
    {
        $this->assertSame([
            'gluten', 'crustaceans', 'egg', 'fish', 'peanut', 'soy', 'dairy', 'tree_nuts', 'celery', 'mustard', 'sesame',
            'sulphites', 'molluscs', 'lupin', 'other',
        ], Allergen::values());
    }

    #[Test]
    public function sin_alergenos_y_sin_gravedad_no_hay_alergias(): void
    {
        $allergies = Allergies::declare([], AllergySeverity::None, null)->unwrap();

        $this->assertTrue($allergies->isEmpty());
        $this->assertSame([], $allergies->codes());
    }

    #[Test]
    public function guarda_los_alergenos_sin_repetir_y_en_el_orden_canonico(): void
    {
        $allergies = Allergies::declare([Allergen::Sesame, Allergen::Peanut, Allergen::Sesame], AllergySeverity::Severe, null)->unwrap();

        $this->assertSame(['peanut', 'sesame'], $allergies->codes());
        $this->assertSame(AllergySeverity::Severe, $allergies->severity);
    }

    #[Test]
    public function con_alergenos_la_gravedad_es_obligatoria_y_sin_ellos_no_se_admite(): void
    {
        $this->assertSame(ErrorCode::AllergyDetailsInvalid, Allergies::declare([Allergen::Egg], AllergySeverity::None, null)->error()->errorCode);
        $this->assertSame(ErrorCode::AllergyDetailsInvalid, Allergies::declare([], AllergySeverity::Mild, 'algo')->error()->errorCode);
    }

    #[Test]
    public function otro_exige_describirlo_en_el_texto_libre(): void
    {
        $this->assertSame(ErrorCode::AllergyDetailsInvalid, Allergies::declare([Allergen::Other], AllergySeverity::Mild, "  \u{00A0} ")->error()->errorCode);
        $this->assertTrue(Allergies::declare([Allergen::Other], AllergySeverity::Mild, 'Kiwi')->isOk());
    }

    #[Test]
    public function una_solicitud_con_alergenos_es_de_salud_y_exige_el_consentimiento(): void
    {
        $rules = BusinessRules::defaults();

        $withoutConsent = Booking::request($this->input([Allergen::Peanut], AllergySeverity::Severe, consent: false), $rules);
        $this->assertSame(ErrorCode::HealthConsentRequired, $withoutConsent->error()->errorCode);

        $booking = Booking::request($this->input([Allergen::Peanut], AllergySeverity::Severe, consent: true), $rules)->unwrap();
        $this->assertTrue($booking->props->hasHealthRestrictions);
        $this->assertSame([Allergen::Peanut], $booking->props->allergens);
        $this->assertSame(AllergySeverity::Severe, $booking->props->allergySeverity);
        $this->assertNull($booking->props->allergiesConfirmedAt);
    }

    #[Test]
    public function una_solicitud_con_alergias_incoherentes_se_rechaza(): void
    {
        $result = Booking::request($this->input([Allergen::Fish], AllergySeverity::None, consent: true), BusinessRules::defaults());

        $this->assertSame(ErrorCode::AllergyDetailsInvalid, $result->error()->errorCode);
    }

    #[Test]
    public function aceptar_una_solicitud_con_alergias_exige_la_confirmacion_expresa_y_la_registra(): void
    {
        $rules = BusinessRules::defaults();
        $request = Booking::request($this->input([Allergen::Peanut], AllergySeverity::Severe, consent: true), $rules)->unwrap();
        $now = B::hoursFromNow(1);

        $refused = $request->accept($now, 'https://pago.test/x', $rules);
        $this->assertSame(ErrorCode::AllergiesNotConfirmed, $refused->error()->errorCode);
        $this->assertSame(['allergens' => ['peanut'], 'allergySeverity' => 'severe'], $refused->error()->details);

        $accepted = $request->accept($now, 'https://pago.test/x', $rules, allergiesConfirmed: true)->unwrap();
        $this->assertEquals($now, $accepted->props->allergiesConfirmedAt);
    }

    #[Test]
    public function sin_alergias_no_se_pide_confirmacion_ni_se_registra(): void
    {
        $rules = BusinessRules::defaults();
        $request = Booking::request($this->input([], AllergySeverity::None, consent: false), $rules)->unwrap();

        $accepted = $request->accept(B::hoursFromNow(1), 'https://pago.test/x', $rules, allergiesConfirmed: true)->unwrap();

        $this->assertNull($accepted->props->allergiesConfirmedAt);
    }

    /** @param  list<Allergen>  $allergens */
    private function input(array $allergens, AllergySeverity $severity, bool $consent): RequestBookingInput
    {
        $rules = BusinessRules::defaults();

        return new RequestBookingInput(
            id: B::BOOKING,
            folio: 'CCMX-ALRG0001',
            dinerId: B::DINER,
            allyId: B::ALLY,
            packageId: B::PACKAGE,
            zoneId: B::ZONE,
            startsAt: B::daysFromNow(30),
            durationMinutes: 180,
            address: 'Calle Mar 12, Sayulita',
            quote: PriceTiers::quote([new PriceTier(2, 12, Money::pesos(1250))], 4, $rules)->unwrap(),
            selections: [],
            dietaryRestrictions: 'Alergia al cacahuate',
            hasHealthRestrictions: false,
            sensitiveDataConsentAt: $consent ? B::now() : null,
            notes: null,
            invoice: null,
            termsVersion: 'terms-test',
            now: B::now(),
            allergens: $allergens,
            allergySeverity: $severity,
        );
    }
}
