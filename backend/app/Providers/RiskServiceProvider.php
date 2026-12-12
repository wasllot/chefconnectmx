<?php

declare(strict_types=1);

namespace App\Providers;

use App\Application\Ports\Risk\ChargebackGateway;
use App\Application\Ports\Risk\ChargebackWebhookReader;
use App\Application\Ports\Risk\DisputeRepository;
use App\Application\Ports\Risk\EmailOutbox;
use App\Application\Ports\Risk\EvidenceStorage;
use App\Application\Ports\Risk\PayoutRiskRepository;
use App\Application\Ports\Risk\RiskNotifier;
use App\Application\ReadModels\Risk\ClaimReader;
use App\Application\ReadModels\Risk\DisputeReader;
use App\Application\ReadModels\Risk\EmailDeliveryReader;
use App\Application\ReadModels\Risk\PayoutRiskReader;
use App\Domain\Rules\RiskRules;
use App\Infrastructure\Mail\EmailDeliveryStore;
use App\Infrastructure\Mail\EmailRiskNotifier;
use App\Infrastructure\Payments\ChargebackTopicReader;
use App\Infrastructure\Payments\MercadoPagoChargebackGateway;
use App\Infrastructure\Payments\SimulatedChargebackGateway;
use App\Infrastructure\Persistence\Risk\MySqlClaimReader;
use App\Infrastructure\Persistence\Risk\MySqlDisputeReader;
use App\Infrastructure\Persistence\Risk\MySqlDisputeRepository;
use App\Infrastructure\Persistence\Risk\MySqlEmailDeliveryReader;
use App\Infrastructure\Persistence\Risk\MySqlPayoutRiskReader;
use App\Infrastructure\Persistence\Risk\MySqlPayoutRiskRepository;
use App\Infrastructure\Storage\LaravelEvidenceStorage;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Dinero y riesgo (F5): reclamaciones con evidencia (M-03), contracargos (M-04), antifraude de la CLABE (M-06) y bandeja de salida
 * de correos (M-07). Contrato en docs/API-F5-DINERO.md.
 */
final class RiskServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RiskRules::class, static function (): RiskRules {
            /** @var array<string, mixed> $risk */
            $risk = (array) config('chefconnect.risk', []);
            $int = static fn (string $key): ?int => is_numeric($risk[$key] ?? null) ? (int) $risk[$key] : null;

            return RiskRules::create(
                claimAllyResponseHours: $int('claim_ally_response_hours'),
                claimEvidenceMaxFiles: $int('claim_evidence_max_files'),
                disputeResponseDays: $int('dispute_response_days'),
                clabeChangeHoldHours: $int('clabe_change_hold_hours'),
                clabeVelocityMaxChanges: $int('clabe_velocity_max_changes'),
            );
        });

        $this->app->singleton(DisputeRepository::class, MySqlDisputeRepository::class);
        $this->app->singleton(PayoutRiskRepository::class, MySqlPayoutRiskRepository::class);
        $this->app->singleton(ClaimReader::class, MySqlClaimReader::class);
        $this->app->singleton(DisputeReader::class, MySqlDisputeReader::class);
        $this->app->singleton(PayoutRiskReader::class, MySqlPayoutRiskReader::class);
        $this->app->singleton(EmailDeliveryReader::class, MySqlEmailDeliveryReader::class);
        $this->app->singleton(EmailDeliveryStore::class);
        $this->app->singleton(EmailOutbox::class, static fn (Application $app): EmailOutbox => $app->make(EmailDeliveryStore::class));
        $this->app->singleton(EvidenceStorage::class, LaravelEvidenceStorage::class);
        $this->app->singleton(RiskNotifier::class, EmailRiskNotifier::class);
        $this->app->singleton(ChargebackWebhookReader::class, ChargebackTopicReader::class);

        // Contracargos reales solo con PAYMENTS_DRIVER=mercadopago; en desarrollo y pruebas, la pasarela simulada.
        $this->app->singleton(ChargebackGateway::class, static fn (Application $app): ChargebackGateway => config('chefconnect.payments.driver') === 'mercadopago'
            ? $app->make(MercadoPagoChargebackGateway::class)
            : $app->make(SimulatedChargebackGateway::class));
    }
}
