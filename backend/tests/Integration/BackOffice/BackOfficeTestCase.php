<?php

declare(strict_types=1);

namespace Tests\Integration\BackOffice;

use App\Application\Ports\BookingRepository;
use App\Application\ReadModels\AdminReader;
use App\Application\ReadModels\CatalogFilters;
use App\Application\ReadModels\CatalogReader;
use App\Domain\Shared\Result;
use Illuminate\Support\Facades\DB;
use Tests\Integration\BackOffice\Support\BookingFlows;
use Tests\IntegrationTestCase;
use Tests\Support\Fakes\ExternalFakes;
use Tests\Support\Fakes\FakeGateway;
use Tests\Support\Fakes\InMemoryFileStorage;
use Tests\Support\Fakes\RecordingAccountNotifier;
use Tests\Support\World;

/**
 * Arnés de las pruebas de administración y postventa (equivale a `createHarness` del TS): MySQL real con el escenario base, los
 * casos de uso de producción resueltos del contenedor y solo lo externo simulado (pasarela, correo, almacenamiento).
 */
abstract class BackOfficeTestCase extends IntegrationTestCase
{
    use BookingFlows;

    protected World $world;

    protected ExternalFakes $fakes;

    protected FakeGateway $gateway;

    protected RecordingAccountNotifier $accountNotifier;

    protected InMemoryFileStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakes = ExternalFakes::bind($this->app);
        $this->gateway = $this->fakes->gateway;
        $this->accountNotifier = $this->fakes->accountNotifier;
        $this->storage = $this->fakes->storage;
        $this->world = $this->seedWorld();
    }

    /**
     * @template T of object
     *
     * @param  class-string<T>  $abstract
     * @return T
     */
    protected function service(string $abstract): object
    {
        return $this->app->make($abstract);
    }

    /**
     * `'ok'` o el código del error (`code` del TS).
     *
     * @param  Result<mixed>  $result
     */
    protected static function code(Result $result): string
    {
        return $result->isOk() ? 'ok' : $result->error()->errorCode->value;
    }

    protected function admin(): AdminReader
    {
        return $this->service(AdminReader::class);
    }

    protected function bookings(): BookingRepository
    {
        return $this->service(BookingRepository::class);
    }

    /**
     * Slugs del catálogo público (`h.catalog.search(filters).map(a => a.slug)`).
     *
     * @return list<string>
     */
    protected function catalogSlugs(?CatalogFilters $filters = null): array
    {
        return array_map(
            static fn ($ally): string => $ally->slug,
            $this->service(CatalogReader::class)->search($filters ?? new CatalogFilters),
        );
    }

    /** Estatus actual de una reserva en la base. */
    protected function bookingStatus(string $bookingId): string
    {
        return (string) DB::table('bookings')->where('id', $bookingId)->value('status');
    }
}
