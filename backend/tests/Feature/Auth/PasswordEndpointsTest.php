<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\DB;
use Tests\Integration\Identity\RecordingAuthLinkNotifier;

/** `POST /api/v1/auth/password/forgot`, `POST /api/v1/auth/email-link/redeem` y `PUT /api/v1/auth/password` */
final class PasswordEndpointsTest extends AuthApiTestCase
{
    public function test_olvide_mi_contrasena_responde_igual_exista_o_no_el_correo(): void
    {
        $this->registerValeria();

        $known = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'valeria@example.test', 'locale' => 'es']);
        $unknown = $this->postJson('/api/v1/auth/password/forgot', ['email' => 'nadie@example.test', 'locale' => 'es']);

        $known->assertOk()->assertExactJson(['data' => null]);
        $unknown->assertOk()->assertExactJson(['data' => null]);
        $this->assertCount(1, $this->notifier->sent);
        $this->assertSame('/es/reset-password', RecordingAuthLinkNotifier::queryParam($this->notifier->lastUrl(), 'next'));
    }

    public function test_olvide_mi_contrasena_valida_la_forma(): void
    {
        $this->assertApiError($this->postJson('/api/v1/auth/password/forgot', ['email' => 'no-es-correo', 'locale' => 'es']), 422, 'validation_failed');
        $this->assertApiError($this->postJson('/api/v1/auth/password/forgot', ['email' => 'valeria@example.test']), 422, 'validation_failed');
    }

    public function test_el_enlace_abre_sesion_y_permite_elegir_otra_contrasena(): void
    {
        $this->registerValeria();
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'valeria@example.test', 'locale' => 'en'])->assertOk();

        $redeemed = $this->postJson('/api/v1/auth/email-link/redeem', ['code' => $this->notifier->lastCode()])->assertOk();
        $this->assertSame(['token', 'user'], array_keys($redeemed->json('data')));
        $redeemed->assertJsonPath('data.user.email', 'valeria@example.test');
        $token = (string) $redeemed->json('data.token');

        $this->api($token, 'PUT', '/api/v1/auth/password', ['newPassword' => 'una-clave-nueva-123'])
            ->assertOk()
            ->assertExactJson(['data' => null]);

        $this->assertApiError($this->login(), 401, 'invalid_credentials');
        $this->login('valeria@example.test', 'una-clave-nueva-123')->assertOk();
    }

    public function test_un_enlace_reusado_vencido_o_inventado_responde_401(): void
    {
        $this->registerValeria();
        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'valeria@example.test', 'locale' => 'es'])->assertOk();
        $code = $this->notifier->lastCode();

        $this->postJson('/api/v1/auth/email-link/redeem', ['code' => $code])->assertOk();
        $this->assertApiError($this->postJson('/api/v1/auth/email-link/redeem', ['code' => $code]), 401, 'invalid_credentials');
        $this->assertApiError($this->postJson('/api/v1/auth/email-link/redeem', ['code' => 'inventado']), 401, 'invalid_credentials');
        $this->assertApiError($this->postJson('/api/v1/auth/email-link/redeem', []), 422, 'validation_failed');

        $this->postJson('/api/v1/auth/password/forgot', ['email' => 'valeria@example.test', 'locale' => 'es'])->assertOk();
        $this->clock->advanceHours(2);
        $this->assertApiError($this->postJson('/api/v1/auth/email-link/redeem', ['code' => $this->notifier->lastCode()]), 401, 'invalid_credentials');
    }

    public function test_cambiar_la_contrasena_exige_sesion_y_al_menos_8_caracteres(): void
    {
        $token = $this->registerValeria();

        $this->assertApiError($this->api(null, 'PUT', '/api/v1/auth/password', ['newPassword' => 'una-clave-nueva-123']), 401, 'unauthenticated');
        $this->assertApiError($this->api($token, 'PUT', '/api/v1/auth/password', ['newPassword' => '1234567']), 422, 'weak_password');
        $this->assertApiError($this->api($token, 'PUT', '/api/v1/auth/password', []), 422, 'validation_failed');
        $this->login()->assertOk(); // la contraseña no cambió
    }

    public function test_la_nueva_contrasena_se_guarda_tal_cual_sin_recortar_espacios(): void
    {
        $token = $this->registerValeria();

        $this->api($token, 'PUT', '/api/v1/auth/password', ['newPassword' => '  con espacios  '])->assertOk();

        $this->login('valeria@example.test', '  con espacios  ')->assertOk();
        $this->assertApiError($this->login('valeria@example.test', 'con espacios'), 401, 'invalid_credentials');
    }

    public function test_cambiar_la_contrasena_cierra_las_demas_sesiones(): void
    {
        $token = $this->registerValeria();
        $otherDevice = (string) $this->login()->assertOk()->json('data.token');

        $this->api($token, 'PUT', '/api/v1/auth/password', ['newPassword' => 'una-clave-nueva-123'])->assertOk();

        $this->api($token, 'GET', '/api/v1/auth/me')->assertOk();
        $this->assertApiError($this->api($otherDevice, 'GET', '/api/v1/auth/me'), 401, 'unauthenticated');
        $this->assertSame(1, DB::table('personal_access_tokens')->count());
    }
}
