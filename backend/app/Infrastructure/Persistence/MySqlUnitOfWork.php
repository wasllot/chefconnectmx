<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Repositories;
use App\Application\Ports\UnitOfWork;
use Illuminate\Database\ConnectionInterface;

/**
 * Unidad de trabajo transaccional sobre la conexión por defecto. Todos los repositorios comparten esa conexión, así que
 * los que entrega `Repositories` participan de la transacción abierta. Ante un deadlock reintenta hasta 3 veces (por eso
 * `$work` no debe tener efectos fuera de la base de datos: los correos y llamadas a la pasarela van antes o después).
 */
final class MySqlUnitOfWork implements UnitOfWork
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Repositories $repositories,
    ) {}

    public function run(callable $work): mixed
    {
        return $this->db->transaction(fn (): mixed => $work($this->repositories), attempts: 3);
    }
}
