<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\DB;

/** `GET /api/v1/auth/me` y `POST /api/v1/auth/logout` */
final class SessionEndpointsTest extends AuthApiTestCase
{
    public function test_me_devuelve_la_persona_de_la_sesion(): void
    {
        $token = $this->registerValeria();

        $this->api($token, 'GET', '/api/v1/auth/me')
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => DB::table('users')->value('id'),
                'role' => 'diner',
                'fullName' => 'Valeria Moreno',
                'email' => 'valeria@example.test',
                'phone' => '+52 322 111 2222',
                'locale' => 'es',
            ]]);
    }

    public function test_sin_token_o_con_un_token_que_no_sirve_responde_401(): void
    {
        $token = $this->registerValeria();
        [$id] = explode('|', $token, 2);

        foreach ([null, 'basura', $id.'|firma-falsa', '999|'.explode('|', $token, 2)[1]] as $invalid) {
            $this->assertApiError($this->api($invalid, 'GET', '/api/v1/auth/me'), 401, 'unauthenticated');
        }
    }

    public function test_cerrar_sesion_revoca_solo_el_token_actual(): void
    {
        $token = $this->registerValeria();
        $otherDevice = (string) $this->login()->assertOk()->json('data.token');

        $this->api($token, 'POST', '/api/v1/auth/logout')->assertOk()->assertExactJson(['data' => null]);

        $this->assertApiError($this->api($token, 'GET', '/api/v1/auth/me'), 401, 'unauthenticated');
        $this->assertApiError($this->api($token, 'POST', '/api/v1/auth/logout'), 401, 'unauthenticated');
        $this->api($otherDevice, 'GET', '/api/v1/auth/me')->assertOk();
    }

    public function test_cerrar_sesion_exige_sesion(): void
    {
        $this->assertApiError($this->api(null, 'POST', '/api/v1/auth/logout'), 401, 'unauthenticated');
    }
}
