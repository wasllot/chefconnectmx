<?php

declare(strict_types=1);

namespace Tests\Integration\Identity;

use App\Application\Ports\PasswordHasher;
use Tests\IntegrationTestCase;

/** Contraseñas (`describe('contraseñas')` de local-identity.test.ts) con el `Hash` de Laravel. */
final class PasswordHasherTest extends IntegrationTestCase
{
    public function test_se_guardan_con_hash_salado_y_se_verifican(): void
    {
        $hasher = $this->app->make(PasswordHasher::class);

        $hash = $hasher->hash('hola-mundo-123');
        $this->assertMatchesRegularExpression('/^\$2y\$\d{2}\$/', $hash);
        $this->assertStringNotContainsString('hola-mundo-123', $hash);
        $this->assertTrue($hasher->verify('hola-mundo-123', $hash));
        $this->assertFalse($hasher->verify('otra', $hash));
        $this->assertNotSame($hash, $hasher->hash('hola-mundo-123')); // sal distinta
    }

    public function test_sin_cuenta_o_sin_contrasena_nunca_coincide_y_no_falla(): void
    {
        $hasher = $this->app->make(PasswordHasher::class);

        $this->assertFalse($hasher->verify('lo-que-sea', null)); // la cuenta no existe: se compara contra un hash ficticio
        $this->assertFalse($hasher->verify('!', '!')); // cuenta sin contraseña (marcador de las pruebas)
        $this->assertFalse($hasher->verify('', ''));
    }
}
