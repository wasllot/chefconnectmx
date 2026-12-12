<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\MessageTemplateRepository;
use App\Application\Ports\StoredMessageTemplate;
use App\Domain\Booking\MessageTemplateDraft;
use App\Domain\Booking\RejectionCode;
use App\Domain\Shared\LocalizedText;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use stdClass;

/** `ally_message_templates` en MySQL. Toda consulta va acotada por `ally_id`: la plantilla de otro aliado "no existe". */
final class MySqlMessageTemplateRepository implements MessageTemplateRepository
{
    private const PURPOSE = 'rejection';

    public function __construct(private readonly ConnectionInterface $db) {}

    public function listForAlly(string $allyId): array
    {
        $templates = [];
        $rows = $this->db->table('ally_message_templates')
            ->where('ally_id', $allyId)
            ->orderBy('name')
            ->orderBy('id')
            ->get();
        foreach ($rows as $row) {
            $templates[] = self::fromRow($row);
        }

        return $templates;
    }

    public function find(string $allyId, string $templateId): ?StoredMessageTemplate
    {
        $row = $this->db->table('ally_message_templates')->where('ally_id', $allyId)->where('id', $templateId)->first();

        return $row === null ? null : self::fromRow($row);
    }

    public function countForAlly(string $allyId): int
    {
        return $this->db->table('ally_message_templates')->where('ally_id', $allyId)->count();
    }

    public function insert(string $allyId, string $templateId, MessageTemplateDraft $draft, DateTimeImmutable $now): void
    {
        $this->db->table('ally_message_templates')->insert([
            'id' => $templateId,
            'ally_id' => $allyId,
            'purpose' => self::PURPOSE,
            ...self::columns($draft),
            'created_at' => Sql::dateTime($now),
            'updated_at' => Sql::dateTime($now),
        ]);
    }

    public function update(string $allyId, string $templateId, MessageTemplateDraft $draft, DateTimeImmutable $now): bool
    {
        // Se revisa la existencia aparte: un UPDATE con los mismos valores afecta 0 filas en MySQL.
        if ($this->find($allyId, $templateId) === null) {
            return false;
        }
        $this->db->table('ally_message_templates')
            ->where('ally_id', $allyId)
            ->where('id', $templateId)
            ->update([...self::columns($draft), 'updated_at' => Sql::dateTime($now)]);

        return true;
    }

    public function delete(string $allyId, string $templateId): bool
    {
        return $this->db->table('ally_message_templates')->where('ally_id', $allyId)->where('id', $templateId)->delete() > 0;
    }

    /** @return array{name: string, reason_code: ?string, body_es: string, body_en: string} */
    private static function columns(MessageTemplateDraft $draft): array
    {
        return [
            'name' => $draft->name,
            'reason_code' => $draft->reasonCode?->value,
            'body_es' => $draft->body->es,
            'body_en' => $draft->body->en,
        ];
    }

    private static function fromRow(stdClass $row): StoredMessageTemplate
    {
        return new StoredMessageTemplate(
            id: (string) $row->id,
            allyId: (string) $row->ally_id,
            purpose: (string) $row->purpose,
            name: (string) $row->name,
            reasonCode: $row->reason_code === null ? null : RejectionCode::tryFrom((string) $row->reason_code),
            body: new LocalizedText((string) $row->body_es, (string) $row->body_en),
            createdAt: Sql::requireDate($row->created_at),
            updatedAt: Sql::requireDate($row->updated_at),
        );
    }
}
