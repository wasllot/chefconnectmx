<?php

declare(strict_types=1);

namespace Tests\Integration\Risk;

use App\Application\Actor;
use App\Application\Ports\Risk\ChargebackGateway;
use App\Application\Ports\Risk\EvidenceStorage;
use App\Application\Ports\Risk\RiskNotifier;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Money\RegisterPayout;
use App\Application\UseCases\Money\RegisterPayoutInput;
use App\Application\UseCases\Money\RegisterPayoutOutput;
use App\Domain\Shared\Result;
use Tests\Integration\BackOffice\BackOfficeTestCase;
use Tests\Integration\Risk\Support\FakeChargebackGateway;
use Tests\Integration\Risk\Support\InMemoryEvidenceStorage;
use Tests\Integration\Risk\Support\RecordingRiskNotifier;

/**
 * Arnés de dinero y riesgo (F5): el de administración y postventa (MySQL real, casos de uso de producción, pasarela y correo
 * simulados) más los dobles propios: pasarela de contracargos, disco de evidencia y avisos de riesgo.
 */
abstract class RiskTestCase extends BackOfficeTestCase
{
    /** CLABE válida (dígito verificador correcto) de las pruebas del estudio. */
    protected const CLABE = '002010077777777771';

    /** Otra CLABE válida. */
    protected const OTHER_CLABE = '012180001234567899';

    protected FakeChargebackGateway $chargebacks;

    protected InMemoryEvidenceStorage $evidence;

    protected RecordingRiskNotifier $riskNotifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chargebacks = new FakeChargebackGateway($this->clock);
        $this->evidence = new InMemoryEvidenceStorage;
        $this->riskNotifier = new RecordingRiskNotifier;
        $this->app->instance(ChargebackGateway::class, $this->chargebacks);
        $this->app->instance(EvidenceStorage::class, $this->evidence);
        $this->app->instance(RiskNotifier::class, $this->riskNotifier);
    }

    protected static function photo(string $name = 'foto.jpg'): UploadedFile
    {
        return new UploadedFile($name, 'image/jpeg', "\xFF\xD8\xFF\xE0".str_repeat('x', 64));
    }

    protected static function pdf(string $name = 'ticket.pdf'): UploadedFile
    {
        return new UploadedFile($name, 'application/pdf', '%PDF-1.4 '.str_repeat('y', 64));
    }

    /**
     * @param  list<string>  $bookingIds
     * @return Result<RegisterPayoutOutput>
     */
    protected function registerPayout(array $bookingIds, ?Actor $actor = null, ?string $allyId = null): Result
    {
        return $this->service(RegisterPayout::class)->execute(new RegisterPayoutInput(
            allyId: $allyId ?? $this->world->allyId,
            bookingIds: $bookingIds,
            transferReference: 'SPEI-778899',
            actor: $actor ?? $this->world->actors['admin'],
        ));
    }
}
