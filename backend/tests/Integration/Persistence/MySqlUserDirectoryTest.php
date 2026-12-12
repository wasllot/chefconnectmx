<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\Ports\SessionUser;
use App\Application\UserRole;
use App\Domain\Shared\Locale;
use App\Infrastructure\Persistence\MySqlUserDirectory;
use Tests\IntegrationTestCase;

/** `MySqlUserDirectory`: datos de negocio de una cuenta. */
final class MySqlUserDirectoryTest extends IntegrationTestCase
{
    public function test_devuelve_los_datos_de_negocio_del_usuario_o_null(): void
    {
        $world = $this->seedWorld();
        $directory = $this->app->make(MySqlUserDirectory::class);

        $this->assertEquals(
            new SessionUser($world->otherDinerId, UserRole::Diner, 'Thomas Reed', 'thomas.reed@example.test', '+52 322 000 0000', Locale::En),
            $directory->findById($world->otherDinerId),
        );
        $this->assertSame(UserRole::Ally, $directory->findById($world->allyUserId)?->role);
        $this->assertSame(UserRole::Admin, $directory->findById($world->adminId)?->role);
        $this->assertNull($directory->findById('00000000-0000-4000-8000-999999999999'));
    }
}
