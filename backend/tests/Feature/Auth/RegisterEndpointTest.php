<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Support\Facades\DB;

/** `POST /api/v1/auth/register` */
final class RegisterEndpointTest extends AuthApiTestCase
{
    public function test_registra_a_un_comensal_y_abre_sesion(): void
    {
        $response = $this->register(['email' => 'Valeria@Example.test'])->assertCreated();

        $this->assertSame(['needsEmailVerification', 'token', 'user'], array_keys($response->json('data')));
        $response->assertJsonPath('data.needsEmailVerification', false);
        $token = $response->json('data.token');
        $this->assertIsString($token);
        $userId = DB::table('users')->value('id');
        $this->assertSame([
            'id' => $userId,
            'role' => 'diner',
            'fullName' => 'Valeria Moreno',
            'email' => 'valeria@example.test',
            'phone' => '+52 322 111 2222',
            'locale' => 'es',
        ], $response->json('data.user'));

        // El token abre la sesión.
        $this->api($token, 'GET', '/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $userId);
    }

    public function test_las_versiones_legales_y_el_rol_los_pone_la_api(): void
    {
        $this->register(['role' => 'admin', 'termsVersion' => 'inventada', 'privacyVersion' => 'inventada'])
            ->assertCreated()
            ->assertJsonPath('data.user.role', 'diner');

        $row = DB::table('users')->first();
        $this->assertNotNull($row);
        $this->assertSame('diner', $row->role);
        $this->assertSame('terms-1', $row->terms_version);
        $this->assertSame('privacy-1', $row->privacy_version);
        $this->assertSame('2027-01-10 18:00:00.000', $row->terms_accepted_at);
    }

    public function test_con_verificacion_obligatoria_no_entrega_token_y_manda_el_enlace(): void
    {
        config(['chefconnect.auth.require_email_verification' => true]);

        $this->register(['locale' => 'en'])
            ->assertCreated()
            ->assertExactJson(['data' => ['needsEmailVerification' => true, 'token' => null, 'user' => null]]);

        $this->assertSame(0, DB::table('personal_access_tokens')->count());
        $this->assertCount(1, $this->notifier->sent);
        $this->assertSame('verify_email', $this->notifier->sent[0]['kind']);
        $this->assertStringStartsWith('https://app.test/auth/callback?code=', $this->notifier->lastUrl());
    }

    public function test_un_correo_ya_registrado_responde_409(): void
    {
        $this->register()->assertCreated();

        $this->assertApiError($this->register(['email' => 'VALERIA@example.test']), 409, 'email_already_registered');
        $this->assertSame(1, DB::table('users')->count());
    }

    public function test_una_contrasena_de_menos_de_8_caracteres_responde_weak_password(): void
    {
        $this->assertApiError($this->register(['password' => '1234567']), 422, 'weak_password');
        $this->assertSame(0, DB::table('users')->count());
    }

    public function test_valida_la_forma_de_la_peticion(): void
    {
        $missing = $this->postJson('/api/v1/auth/register', []);
        $this->assertApiError($missing, 422, 'validation_failed');
        $this->assertEqualsCanonicalizing(
            ['fullName', 'email', 'phone', 'password', 'locale'],
            array_keys($missing->json('error.details.fields')),
        );

        foreach ([
            'fullName' => 'V',
            'email' => 'no-es-un-correo',
            'phone' => '123',
            'password' => str_repeat('x', 201),
            'locale' => 'fr',
        ] as $field => $value) {
            $response = $this->register([$field => $value]);
            $this->assertApiError($response, 422, 'validation_failed');
            $this->assertSame([$field], array_keys($response->json('error.details.fields')), $field);
        }
        $this->assertSame(0, DB::table('users')->count());
    }
}
