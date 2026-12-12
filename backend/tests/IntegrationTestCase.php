<?php

declare(strict_types=1);

namespace Tests;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Psr\Log\LoggerInterface;
use Tests\Support\FixedClock;
use Tests\Support\RecordingLogger;
use Tests\Support\SequentialIds;
use Tests\Support\World;

/**
 * Base de las pruebas de integración: MySQL/MariaDB real (cada prueba corre dentro de una transacción que se revierte), con
 * los datos de referencia cargados, reloj fijo, identificadores secuenciales y un log que se puede inspeccionar. Cada área
 * agrega sus propios dobles (pasarela, notificador, almacenamiento, traductor) en su prueba o en una subclase.
 */
abstract class IntegrationTestCase extends TestCase
{
    use RefreshDatabase;

    protected FixedClock $clock;

    protected SequentialIds $ids;

    protected RecordingLogger $logger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferenceDataSeeder::class);

        $this->clock = new FixedClock;
        $this->ids = new SequentialIds;
        $this->logger = new RecordingLogger;
        $this->app->instance(Clock::class, $this->clock);
        $this->app->instance(IdGenerator::class, $this->ids);
        $this->app->instance(LoggerInterface::class, $this->logger);
    }

    /** Crea el escenario base (ver `World`). */
    protected function seedWorld(): World
    {
        return World::seed();
    }
}
