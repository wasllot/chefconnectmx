<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

use App\Application\Ports\Clock;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/**
 * Bandeja de correos de desarrollo (tabla `outbox_messages`; equivale al `OutboxMailer` del TS, que los guardaba en memoria).
 * La escribe el transporte `outbox` (`MAIL_MAILER=outbox`) y la lee `GET /api/v1/dev/outbox`.
 */
final class Outbox
{
    private const MAX_SUBJECT = 255;

    private const MAX_ADDRESS = 255;

    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
    ) {}

    public function store(string $to, string $subject, string $text, string $html): void
    {
        $this->db->table('outbox_messages')->insert([
            'to_address' => mb_substr($to, 0, self::MAX_ADDRESS),
            'subject' => mb_substr($subject, 0, self::MAX_SUBJECT),
            'body_text' => $text,
            'body_html' => $html,
            'created_at' => Sql::dateTime($this->clock->now()),
        ]);
    }

    /**
     * Los correos más recientes primero.
     *
     * @return list<OutboxMessage>
     */
    public function latest(int $limit = 100): array
    {
        $rows = $this->db->table('outbox_messages')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $messages = [];
        foreach ($rows as $row) {
            $messages[] = new OutboxMessage(
                id: (int) $row->id,
                to: (string) $row->to_address,
                subject: (string) $row->subject,
                text: (string) $row->body_text,
                html: (string) $row->body_html,
                createdAt: Sql::requireDate($row->created_at),
            );
        }

        return $messages;
    }
}
