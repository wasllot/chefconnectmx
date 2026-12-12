<?php

declare(strict_types=1);

namespace Tests\Feature\Catalog;

use App\Domain\Rules\BusinessRules;
use Tests\TestCase;

/** `GET /api/v1/meta` */
final class MetaEndpointTest extends TestCase
{
    public function test_publica_las_reglas_de_negocio_con_las_mismas_claves_que_el_ts(): void
    {
        $response = $this->getJson('/api/v1/meta')->assertOk();

        // `DEFAULT_BUSINESS_RULES` de src/domain/rules/business-rules.ts, tal cual.
        $this->assertSame([
            'commissionBps' => 1800,
            'minLeadTimeHours' => 48,
            'responseWindowHours' => 24,
            'urgentThresholdHours' => 72,
            'urgentWindowHours' => 6,
            'payoutDelayHours' => 48,
            'claimWindowHours' => ['noncompliance' => 1, 'health' => 24, 'damage' => 24],
            'cancellation' => [
                'fullRefundMoreThanDays' => 20,
                'partialRefundMoreThanDays' => 7,
                'partialRefundBps' => 5000,
                'rescheduleWindowMonths' => 6,
            ],
            'packages' => ['min' => 3, 'max' => 4],
            'ally' => [
                'minExperienceYears' => 2,
                'bioWords' => ['min' => 80, 'max' => 120],
                'minGalleryPhotos' => 3,
                'warningsBeforeRemoval' => 2,
            ],
            'gatewayFeeOnFulfilledBooking' => 'platform',
            'refundProcessingBusinessDays' => ['min' => 5, 'max' => 10],
            'operations' => [
                'reminderHours' => [168, 48, 24, 3],
                'attendanceReminderHours' => 24,
                'checkInOpensMinutesBefore' => 240,
                'checkInClosesMinutesAfter' => 360,
            ],
        ], $response->json('data.rules'));
    }

    public function test_publica_versiones_legales_contacto_y_la_base_de_las_fotos(): void
    {
        config([
            'chefconnect.terms_version' => 'terms-2027-01',
            'chefconnect.privacy_version' => 'privacy-2027-01',
            'chefconnect.support_email' => 'ayuda@example.test',
            'chefconnect.whatsapp_number' => null,
        ]);

        $response = $this->getJson('/api/v1/meta')->assertOk();

        $this->assertSame(['rules', 'termsVersion', 'privacyVersion', 'supportEmail', 'whatsappNumber', 'mediaBaseUrl'], array_keys($response->json('data')));
        $response->assertJsonPath('data.termsVersion', 'terms-2027-01')
            ->assertJsonPath('data.privacyVersion', 'privacy-2027-01')
            ->assertJsonPath('data.supportEmail', 'ayuda@example.test')
            ->assertJsonPath('data.whatsappNumber', null)
            // URL pública del disco `ally-media`, sin barra final: el front arma `{mediaBaseUrl}/{ruta}`.
            ->assertJsonPath('data.mediaBaseUrl', 'http://localhost/storage/ally-media');

        config(['chefconnect.whatsapp_number' => '+523221234567']);
        $this->getJson('/api/v1/meta')->assertJsonPath('data.whatsappNumber', '+523221234567');
    }

    public function test_refleja_los_ajustes_de_las_reglas(): void
    {
        $this->app->instance(BusinessRules::class, BusinessRules::create(commissionBps: 1500, gatewayFeeOnFulfilledBooking: 'ally'));

        $this->getJson('/api/v1/meta')
            ->assertOk()
            ->assertJsonPath('data.rules.commissionBps', 1500)
            ->assertJsonPath('data.rules.gatewayFeeOnFulfilledBooking', 'ally');
    }

    public function test_publica_el_plazo_de_reembolso_de_la_pasarela_que_este_configurado(): void
    {
        $this->app->instance(BusinessRules::class, BusinessRules::fromOverrides([
            'refundProcessingBusinessDays' => ['min' => 3, 'max' => 7],
        ]));

        $this->getJson('/api/v1/meta')
            ->assertOk()
            ->assertJsonPath('data.rules.refundProcessingBusinessDays', ['min' => 3, 'max' => 7]);
    }
}
