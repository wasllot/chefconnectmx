<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\CmsTransaction;
use Illuminate\Database\ConnectionInterface;

/**
 * Transacción del CMS sobre la conexión por defecto (todos sus repositorios la comparten). Reintenta hasta 3 veces ante un
 * deadlock, así que `$work` no debe tener efectos fuera de la base de datos.
 */
final class MySqlCmsTransaction implements CmsTransaction
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function run(callable $work): mixed
    {
        return $this->db->transaction(static fn (): mixed => $work(), attempts: 3);
    }
}
