<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\WebhookEventRepository;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/**
 * Eventos de webhook ya procesados (equivale a `PostgresWebhookEventRepository`). La llave única `(provider, event_key)` hace
 * atómico el "solo una vez": `INSERT IGNORE` y se revisa si la fila entró. (A diferencia de PostgreSQL, un INSERT fallido no
 * abortaría la transacción en MySQL, pero aquí ni siquiera falla: se ignora.)
 */
final class MySqlWebhookEventRepository implements WebhookEventRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {}

    public function registerOnce(string $provider, string $eventKey): bool
    {
        $inserted = $this->db->table('webhook_events')->insertOrIgnore([
            'id' => $this->ids->uuid(),
            'provider' => $provider,
            'event_key' => $eventKey,
            'received_at' => Sql::dateTime($this->clock->now()),
        ]);

        return $inserted === 1;
    }
}
