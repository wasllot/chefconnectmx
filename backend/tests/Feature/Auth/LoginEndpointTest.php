<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\DB;

/** `POST /api/v1/auth/login` */
final class LoginEndpointTest extends AuthApiTestCase
{
    public function test_inicia_sesion_y_devuelve_token_y_persona(): void
    {
        $this->registerValeria();

        $response = $this->login('VALERIA@example.test')->assertOk();

        $this->assertSame(['token', 'user'], array_keys($response->json('data')));
        $response->assertJsonPath('data.user.email', 'valeria@example.test')
            ->assertJsonPath('data.user.role', 'diner')
            ->assertJsonPath('data.user.locale', 'es');
        $this->api((string) $response->json('data.token'), 'GET', '/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'valeria@example.test');
    }

    public function test_credenciales_invalidas_responden_401_igual_exista_o_no_el_correo(): void
    {
        $this->registerValeria();

        $wrong = $this->login('valeria@example.test', 'incorrecta');
        $unknown = $this->login('nadie@example.test');

        $this->assertApiError($wrong, 401, 'invalid_credentials');
        $this->assertApiError($unknown, 401, 'invalid_credentials');
        $this->assertSame($wrong->json(), $unknown->json());
    }

    public function test_sin_verificar_el_correo_responde_403_y_reenvia_el_enlace(): void
    {
        config(['chefconnect.auth.require_email_verification' => true]);
        $this->register()->assertCreated();

        $this->assertApiError($this->login(), 403, 'email_not_verified');
        $this->assertCount(2, $this->notifier->sent);

        // Al canjear el enlace queda verificado y ya puede entrar.
        $this->postJson('/api/v1/auth/email-link/redeem', ['code' => $this->notifier->lastCode()])->assertOk();
        $this->assertNotNull(DB::table('users')->value('email_verified_at'));
        $this->login()->assertOk();
    }

    public function test_valida_la_forma_de_la_peticion(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/login', []), 422, 'validation_failed');
        $this->assertApiError($this->postJson('/api/v1/auth/login', ['email' => 'a@b.c']), 422, 'validation_failed');
        $this->assertApiError($this->login('valeria@example.test', str_repeat('x', 201)), 422, 'validation_failed');
    }

    public function test_limita_los_intentos_seguidos_con_el_mismo_correo(): void
    {
        // Límite `auth`: 8 peticiones por minuto con el mismo correo desde la misma IP; el registro ya cuenta como una.
        $this->registerValeria();

        for ($attempt = 1; $attempt <= 7; $attempt++) {
            $this->assertApiError($this->login('valeria@example.test', "intento-{$attempt}"), 401, 'invalid_credentials');
        }

        // Ni con la contraseña correcta: hay que esperar.
        $this->assertApiError($this->login(), 429, 'too_many_requests');
        // Otro correo desde la misma IP todavía puede intentarlo (el límite por IP es más alto).
        $this->assertApiError($this->login('nadie@example.test'), 401, 'invalid_credentials');
    }
}
