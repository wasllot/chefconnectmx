<?php

declare(strict_types=1);

namespace Tests\Feature\BackOffice;

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\Integration\BackOffice\BackOfficeTestCase;

/**
 * Base de las pruebas HTTP de administración y postventa: el mismo arnés que las de integración (MySQL real, escenario base, dobles
 * de lo externo) y la persona autenticada con `Sanctum::actingAs`.
 */
abstract class BackOfficeApiTestCase extends BackOfficeTestCase
{
    protected const API = '/api/v1';

    /**
     * Sesión de una persona del escenario (`diner`, `otherDiner`, `ally`, `otherAlly`, `admin`). Antes se olvida la anterior: en las
     * pruebas la aplicación es la misma entre peticiones y el guardia la recordaría.
     */
    protected function actingAsWorld(string $who): static
    {
        $this->app['auth']->forgetGuards();
        $user = User::query()->find($this->world->actors[$who]->userId);
        $this->assertInstanceOf(User::class, $user);
        Sanctum::actingAs($user);

        return $this;
    }

    /** Sin sesión. */
    protected function asGuest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /** @param  TestResponse<Response>  $response */
    protected function assertApiError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)->assertJsonPath('error.code', $code);
        $this->assertIsString($response->json('error.message'));
        $this->assertIsArray($response->json('error.details'));
    }
}
