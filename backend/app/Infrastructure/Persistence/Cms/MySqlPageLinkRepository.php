<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\PageLinkRecord;
use App\Application\Ports\Cms\PageLinkRepository;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/** Enlaces de lo publicado (`page_links`). */
final class MySqlPageLinkRepository implements PageLinkRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function replace(string $fromType, string $fromId, array $links, DateTimeImmutable $now): void
    {
        $this->db->table('page_links')->where('from_type', $fromType)->where('from_id', $fromId)->delete();
        if ($links === []) {
            return;
        }
        $updatedAt = Sql::dateTime($now);
        foreach (array_chunk($links, 200) as $chunk) {
            $this->db->table('page_links')->insert(array_map(static fn (PageLinkRecord $link): array => [
                'from_type' => $fromType,
                'from_id' => $fromId,
                'locale' => $link->locale,
                'to_path' => $link->toPath,
                'to_url' => $link->toUrl,
                'anchor_text' => $link->anchorText,
                'rel' => $link->rel,
                'is_internal' => $link->isInternal,
                'updated_at' => $updatedAt,
            ], $chunk));
        }
    }
}
