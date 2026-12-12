<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/** Bitácora de acciones sensibles (RF-17; equivale a `PostgresAuditLog`). */
final class MySqlAuditLog implements AuditLog
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    public function record(AuditEntry $entry): void
    {
        $this->db->table('audit_log')->insert([
            'actor_id' => $entry->actorId,
            'action' => $entry->action,
            'entity' => $entry->entity,
            'entity_id' => $entry->entityId,
            // Siempre un objeto JSON (`{}` si no hay detalle), como `JSON.stringify(entry.detail ?? {})`.
            'detail' => Sql::json((object) $entry->detail),
            'created_at' => Sql::dateTime($this->clock->now()),
        ]);
    }
}
