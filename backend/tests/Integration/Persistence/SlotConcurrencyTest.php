<?php

declare(strict_types=1);

namespace Tests\Integration\Persistence;

use App\Application\Errors\SlotTakenError;
use App\Domain\Booking\BookingStatus;
use App\Infrastructure\Persistence\MySqlBookingRepository;
use Database\Seeders\ReferenceDataSeeder;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Support\World;
use Tests\TestCase;

/**
 * Concurrencia REAL de la garantía de no empalme de `MySqlBookingRepository`, con dos conexiones a MySQL/MariaDB.
 *
 * ## Patrón (para quien escriba otra prueba de concurrencia)
 *
 * - No extiende `IntegrationTestCase` porque `RefreshDatabase` envuelve la prueba en una transacción de la conexión por defecto,
 *   y la segunda conexión no ve datos sin confirmar. Usa `DatabaseTruncation`: los datos se confirman de verdad, y al
 *   terminar se vacían todas las tablas (`tearDown`) para que las pruebas con `RefreshDatabase` que corran después en el mismo
 *   proceso partan de una base limpia (ellas ya no vuelven a migrar).
 * - La segunda conexión es un clon de la configuración por defecto: `config(['database.connections.second' => …])` +
 *   `DB::connection('second')`. Cada conexión tiene su propio repositorio (`new MySqlBookingRepository($conexion)`).
 * - En la conexión B se baja `innodb_lock_wait_timeout` a 1 s: si B tiene que esperar un candado que A no suelta, falla con el
 *   error 1205 ("Lock wait timeout exceeded") en lugar de colgarse. Eso prueba que B se formó detrás de A.
 * - PHP es de un solo hilo: A abre su transacción y la deja abierta (sin esperar nada), B choca con el candado y falla por tiempo,
 *   luego A confirma y B reintenta.
 */
final class SlotConcurrencyTest extends TestCase
{
    use BookingFixtures;
    use DatabaseTruncation;

    private World $world;

    private Connection $a;

    private Connection $b;

    private MySqlBookingRepository $repoA;

    private MySqlBookingRepository $repoB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ReferenceDataSeeder::class);
        $this->world = World::seed();

        $default = (string) config('database.default');
        config(['database.connections.second' => config("database.connections.{$default}")]);
        $this->a = DB::connection();
        $this->b = DB::connection('second');
        $this->b->statement('SET SESSION innodb_lock_wait_timeout = 1');
        $this->a->statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $this->b->statement('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');

        $this->repoA = new MySqlBookingRepository($this->a);
        $this->repoB = new MySqlBookingRepository($this->b);
    }

    protected function tearDown(): void
    {
        // Suelta cualquier candado pendiente, cierra la segunda conexión y vacía lo que se confirmó.
        foreach ([$this->b, $this->a] as $connection) {
            while ($connection->transactionLevel() > 0) {
                $connection->rollBack();
            }
        }
        DB::purge('second');
        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    public function test_dos_aceptaciones_empalmadas_simultaneas_se_serializan_y_la_segunda_falla(): void
    {
        // A aparta el horario y deja la transacción abierta (todavía tiene el candado del aliado).
        $this->a->beginTransaction();
        $this->repoA->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z', BookingStatus::Accepted));

        // B intenta apartar un horario empalmado del mismo aliado: tiene que esperar el candado y vence el tiempo.
        $this->b->beginTransaction();
        $started = microtime(true);
        try {
            $this->repoB->insert($this->aHeldBooking($this->world, 2, '2027-03-01T04:00:00Z', '2027-03-01T07:00:00Z', BookingStatus::Accepted));
            $this->fail('B debió esperar el candado del aliado que tiene A');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1] ?? null, $e->getMessage());
            $this->assertGreaterThanOrEqual(0.9, microtime(true) - $started, 'B debió esperar el candado, no fallar de inmediato');
        } finally {
            $this->b->rollBack();
        }

        // A confirma; B reintenta (ahora en su propia transacción) y ve el evento de A.
        $this->a->commit();
        try {
            $this->repoB->insert($this->aHeldBooking($this->world, 2, '2027-03-01T04:00:00Z', '2027-03-01T07:00:00Z', BookingStatus::Accepted));
            $this->fail('Debió lanzar SlotTakenError');
        } catch (SlotTakenError) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame([self::bookingId(1)], $this->b->table('bookings')->pluck('id')->all());
    }

    public function test_la_revision_de_empalme_no_se_engana_con_una_instantanea_vieja(): void
    {
        // B lee algo antes: en REPEATABLE READ eso fija su instantánea (todavía sin reservas).
        $this->b->beginTransaction();
        $this->assertSame(0, $this->b->table('bookings')->count());

        // Mientras tanto A aparta el horario y confirma (el repositorio abre y cierra su propia transacción).
        $this->repoA->insert($this->aHeldBooking($this->world, 1, '2027-03-01T02:00:00Z', '2027-03-01T05:00:00Z', BookingStatus::Accepted));
        $this->assertSame(0, $this->b->table('bookings')->count(), 'La instantánea de B no debe ver la reserva de A');

        // Aun así, la revisión de B usa una lectura con candado y ve lo último confirmado.
        try {
            $this->repoB->insert($this->aHeldBooking($this->world, 2, '2027-03-01T03:00:00Z', '2027-03-01T06:00:00Z', BookingStatus::Accepted));
            $this->fail('Debió lanzar SlotTakenError');
        } catch (SlotTakenError) {
            $this->addToAssertionCount(1);
        } finally {
            $this->b->rollBack();
        }

        $this->assertSame(1, $this->a->table('bookings')->count());
    }

    public function test_lock_by_folio_bloquea_la_reserva_hasta_que_termina_la_transaccion(): void
    {
        $this->repoA->insert($this->aBooking($this->world, 1));

        $this->a->beginTransaction();
        $this->assertNotNull($this->repoA->lockByFolio(self::folio(1)));

        $this->b->beginTransaction();
        try {
            $this->repoB->lockByFolio(self::folio(1));
            $this->fail('B debió esperar el candado de la reserva');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1] ?? null, $e->getMessage());
        } finally {
            $this->b->rollBack();
        }

        $this->a->rollBack();
        $this->b->beginTransaction();
        $this->assertSame(self::folio(1), $this->repoB->lockById(self::bookingId(1))?->props->folio);
        $this->b->rollBack();
    }
}
