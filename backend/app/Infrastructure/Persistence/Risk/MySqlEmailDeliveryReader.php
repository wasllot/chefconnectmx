<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Risk;

use App\Application\ReadModels\Panels\Page;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Risk\EmailDeliveryDetail;
use App\Application\ReadModels\Risk\EmailDeliveryReader;
use App\Application\ReadModels\Risk\EmailDeliveryRow;
use App\Application\ReadModels\Risk\EmailDeliveryStatus;
use App\Application\ReadModels\Risk\EmailFilters;
use App\Infrastructure\Persistence\Panels\PanelSql;
use App\Infrastructure\Persistence\Support\Sql;
use Illuminate\Database\ConnectionInterface;

/** Lectura de la bandeja de salida de correos (`email_deliveries`, M-07). */
final class MySqlEmailDeliveryReader implements EmailDeliveryReader
{
    private const ROW_COLUMNS = ['id', 'kind', 'to_address', 'subject', 'status', 'attempts', 'last_error', 'next_attempt_at', 'sent_at', 'created_at'];

    public function __construct(private readonly ConnectionInterface $db) {}

    public function page(EmailFilters $filters, PageRequest $page): Page
    {
        $base = $this->db->table('email_deliveries');
        if ($filters->statuses !== []) {
            $base->whereIn('status', array_map(static fn (EmailDeliveryStatus $s): string => $s->value, $filters->statuses));
        }
        if ($filters->kind !== null) {
            $base->where('kind', $filters->kind);
        }
        PanelSql::search($base, $page->q, ['to_address', 'subject']);

        return PanelSql::page(
            $base,
            $page,
            'created_at',
            true,
            'id',
            static function ($query): void {
                $query->select(self::ROW_COLUMNS);
            },
            static fn (object $row): EmailDeliveryRow => self::toRow($row),
        );
    }

    public function find(int $id): ?EmailDeliveryDetail
    {
        $row = $this->db->table('email_deliveries')->select([...self::ROW_COLUMNS, 'body_text', 'body_html'])->where('id', $id)->first();

        return $row === null ? null : new EmailDeliveryDetail(
            self::toRow($row),
            self::redact((string) $row->body_text),
            self::redact((string) $row->body_html),
        );
    }

    /**
     * Oculta los códigos de un solo uso de los enlaces (verificación de correo, restablecer contraseña): quien administra ve el
     * correo, pero no puede usar el enlace de otra persona. El cuerpo guardado no cambia (el reenvío lo manda completo).
     */
    private static function redact(string $body): string
    {
        return (string) preg_replace('/([?&](?:amp;)?code=)[^&"\'\s<]+/', '$1•••', $body);
    }

    public function kinds(): array
    {
        return $this->db->table('email_deliveries')->distinct()->orderBy('kind')->pluck('kind')->map(static fn (mixed $k): string => (string) $k)->values()->all();
    }

    public function statusCounts(): array
    {
        $counts = array_fill_keys(array_map(static fn (EmailDeliveryStatus $s): string => $s->value, EmailDeliveryStatus::cases()), 0);
        foreach ($this->db->table('email_deliveries')->groupBy('status')->selectRaw('status, COUNT(*) as total')->get() as $row) {
            $counts[(string) $row->status] = (int) $row->total;
        }

        return $counts;
    }

    private static function toRow(object $row): EmailDeliveryRow
    {
        return new EmailDeliveryRow(
            id: (int) $row->id,
            kind: (string) $row->kind,
            to: (string) $row->to_address,
            subject: (string) $row->subject,
            status: EmailDeliveryStatus::from((string) $row->status),
            attempts: (int) $row->attempts,
            lastError: PanelSql::stringOrNull($row->last_error),
            nextAttemptAt: Sql::toDate($row->next_attempt_at),
            sentAt: Sql::toDate($row->sent_at),
            createdAt: Sql::requireDate($row->created_at),
        );
    }
}
