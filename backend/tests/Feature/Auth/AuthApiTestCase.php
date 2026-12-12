<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Application\Ports\AuthLinkNotifier;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Integration\Identity\RecordingAuthLinkNotifier;
use Tests\IntegrationTestCase;

/**
 * Base de las pruebas HTTP de cuentas (`/api/v1/auth/*`): MySQL real, Sanctum real y el correo simulado. Los enlaces apuntan a
 * `https://app.test` y, por defecto, no se exige verificar el correo.
 */
abstract class AuthApiTestCase extends IntegrationTestCase
{
    protected const PASSWORD = 'una-clave-segura';

    protected RecordingAuthLinkNotifier $notifier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->notifier = new RecordingAuthLinkNotifier;
        $this->app->instance(AuthLinkNotifier::class, $this->notifier);
        config([
            'chefconnect.frontend_url' => 'https://app.test',
            'chefconnect.terms_version' => 'terms-1',
            'chefconnect.privacy_version' => 'privacy-1',
            'chefconnect.auth.require_email_verification' => false,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return TestResponse<Response>
     */
    protected function register(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/v1/auth/register', $overrides + [
            'fullName' => 'Valeria Moreno',
            'email' => 'valeria@example.test',
            'phone' => '+52 322 111 2222',
            'password' => self::PASSWORD,
            'locale' => 'es',
        ]);
    }

    /** Registra a Valeria y devuelve su token. */
    protected function registerValeria(): string
    {
        return (string) $this->register()->assertCreated()->json('data.token');
    }

    /** @return TestResponse<Response> */
    protected function login(string $email = 'valeria@example.test', string $password = self::PASSWORD): TestResponse
    {
        return $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password]);
    }

    /**
     * Petición con el token Bearer. Antes se olvida la persona autenticada en la petición anterior: en las pruebas la aplicación
     * es la misma entre peticiones y el guardia de Sanctum la recordaría (en producción cada petición empieza de cero).
     *
     * @param  array<string, mixed>  $data
     * @return TestResponse<Response>
     */
    protected function api(?string $token, string $method, string $uri, array $data = []): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $headers = $token === null ? [] : ['Authorization' => 'Bearer '.$token];

        return $this->json($method, $uri, $data, $headers);
    }

    /** @param  TestResponse<Response>  $response */
    protected function assertApiError(TestResponse $response, int $status, string $code): void
    {
        $response->assertStatus($status)->assertJsonPath('error.code', $code);
        $this->assertIsString($response->json('error.message'));
        $this->assertIsArray($response->json('error.details'));
    }
}
