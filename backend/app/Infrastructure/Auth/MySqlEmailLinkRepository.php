<?php

declare(strict_types=1);

namespace App\Infrastructure\Auth;

use App\Application\Ports\ConsumedEmailLink;
use App\Application\Ports\EmailLinkRepository;
use App\Application\Ports\EmailLinkType;
use App\Application\Ports\NewEmailLink;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/** Enlaces de un solo uso en `email_links`: solo el SHA-256 del código; un enlace usado o vencido ya no se puede canjear. */
final readonly class MySqlEmailLinkRepository implements EmailLinkRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function create(NewEmailLink $link): void
    {
        $this->db->table('email_links')->insert([
            'id' => $link->id,
            'user_id' => $link->userId,
            'type' => $link->type->value,
            'token_hash' => $link->tokenHash,
            'expires_at' => Sql::dateTime($link->expiresAt),
            'used_at' => null,
            'created_at' => Sql::dateTime($link->createdAt),
        ]);
    }

    public function consume(string $tokenHash, DateTimeImmutable $now): ?ConsumedEmailLink
    {
        $row = $this->db->table('email_links')->where('token_hash', $tokenHash)->first(['id', 'user_id', 'type']);
        if ($row === null) {
            return null;
        }

        // Un solo UPDATE condicionado: si dos canjes llegan a la vez, solo uno cambia la fila.
        $claimed = $this->db->table('email_links')
            ->where('id', $row->id)
            ->whereNull('used_at')
            ->where('expires_at', '>', Sql::dateTime($now))
            ->update(['used_at' => Sql::dateTime($now)]);

        return $claimed === 1
            ? new ConsumedEmailLink((string) $row->user_id, EmailLinkType::from((string) $row->type))
            : null;
    }

    public function invalidatePending(string $userId, EmailLinkType $type, DateTimeImmutable $at): void
    {
        $this->db->table('email_links')
            ->where('user_id', $userId)
            ->where('type', $type->value)
            ->whereNull('used_at')
            ->update(['used_at' => Sql::dateTime($at)]);
    }
}
