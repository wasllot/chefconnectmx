<?php

declare(strict_types=1);

namespace Tests\Feature\Panels;

use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Moderation\SubmitAllyApplication;
use App\Application\UseCases\Moderation\SubmitAllyApplicationInput;
use App\Domain\Ally\AllyDocumentType;
use App\Domain\Ally\AllyType;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\Integration\BackOffice\Support\BookingFlows;
use Tests\IntegrationTestCase;
use Tests\Support\Fakes\ExternalFakes;
use Tests\Support\Fakes\FakeGateway;
use Tests\Support\World;

/**
 * Base de las pruebas HTTP de los paneles (F4): MySQL real con el escenario base, los casos de uso de producción y solo lo externo
 * simulado; la persona autenticada con `Sanctum::actingAs`. Los escenarios se arman con los casos de uso reales de reservas
 * (`BookingFlows`), así las cifras del panel salen de datos escritos igual que en producción.
 */
abstract class PanelsApiTestCase extends IntegrationTestCase
{
    use BookingFlows;

    protected const API = '/api/v1';

    protected World $world;

    protected ExternalFakes $fakes;

    protected FakeGateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakes = ExternalFakes::bind($this->app);
        $this->gateway = $this->fakes->gateway;
        $this->world = $this->seedWorld();
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $abstract
     * @return T
     */
    protected function service(string $abstract): object
    {
        return $this->app->make($abstract);
    }

    /** Sesión de una persona del escenario (`diner`, `otherDiner`, `ally`, `otherAlly`, `admin`). */
    protected function actingAsWorld(string $who): static
    {
        $this->app['auth']->forgetGuards();
        $user = User::query()->find($this->world->actors[$who]->userId);
        $this->assertInstanceOf(User::class, $user);
        Sanctum::actingAs($user);

        return $this;
    }

    protected function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /** @param  TestResponse<Response>  $response */
    protected function assertApiError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)->assertJsonPath('error.code', $code);
    }

    /** Solicitud de alta de Thomas (comensal) como mixólogo: queda un aliado `pending`. Devuelve su id. */
    protected function submitApplication(): string
    {
        return $this->service(SubmitAllyApplication::class)->execute(new SubmitAllyApplicationInput(
            actor: $this->world->actors['otherDiner'],
            type: AllyType::Mixologist,
            displayName: 'Thomas Reed Cocteles',
            yearsOfExperience: 5,
            languages: ['English', 'Español'],
            transport: 'Auto propio',
            certifications: null,
            curp: 'HEGG560427MVZRRL04',
            rfc: 'GODE561231GR8',
            files: array_combine(
                array_map(static fn (AllyDocumentType $t): string => $t->value, AllyDocumentType::cases()),
                array_map(static fn (AllyDocumentType $t): UploadedFile => new UploadedFile("{$t->value}.pdf", 'x', $t === AllyDocumentType::ProfessionalPhoto ? "\x89PNG\r\n\x1a\n" : '%PDF-1.4'), AllyDocumentType::cases()),
            ),
        ))->unwrap();
    }
}
