<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Testing\TestResponse;

/**
 * La IP del visitante que reenvía el servidor del front (`X-Client-Ip` con `X-Internal-Key`): sin ella, todos los
 * visitantes compartirían los límites de uso de la IP de ese servidor.
 */
final class ForwardedClientIpTest extends AuthApiTestCase
{
    private const KEY = 'clave-de-servicio-de-prueba';

    protected function setUp(): void
    {
        parent::setUp();
        config(['chefconnect.cms.internal_api_key' => self::KEY]);
    }

    public function test_cada_visitante_tiene_su_propio_limite_de_intentos(): void
    {
        // Límite `auth` por IP: 20 por minuto. Correos distintos para no tocar el límite por correo.
        $this->exhaustIpLimit('203.0.113.7', self::KEY);

        $this->assertApiError($this->loginFrom('203.0.113.7', self::KEY, 'otro@example.test'), 429, 'too_many_requests');
        // Otro visitante, detrás del mismo servidor del front, todavía puede iniciar sesión.
        $this->assertApiError($this->loginFrom('198.51.100.4', self::KEY, 'otro@example.test'), 401, 'invalid_credentials');
    }

    public function test_sin_la_clave_de_servicio_la_ip_reenviada_se_ignora(): void
    {
        $this->exhaustIpLimit('203.0.113.7', 'clave-falsa');

        // Cambiar `X-Client-Ip` sin la clave no esquiva el límite: cuenta la IP de la conexión.
        $this->assertApiError($this->loginFrom('198.51.100.4', 'clave-falsa', 'otro@example.test'), 429, 'too_many_requests');
    }

    public function test_una_ip_invalida_se_ignora_aunque_traiga_la_clave(): void
    {
        $this->exhaustIpLimit('no-es-una-ip', self::KEY);

        $this->assertApiError($this->loginFrom('198.51.100.4', 'sin-clave', 'otro@example.test'), 429, 'too_many_requests');
    }

    private function exhaustIpLimit(string $ip, string $key): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->assertApiError($this->loginFrom($ip, $key, "intento-{$attempt}@example.test"), 401, 'invalid_credentials');
        }
    }

    private function loginFrom(string $ip, string $key, string $email): TestResponse
    {
        return $this->withHeaders(['X-Client-Ip' => $ip, 'X-Internal-Key' => $key])
            ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'una-contrasena-cualquiera']);
    }
}
