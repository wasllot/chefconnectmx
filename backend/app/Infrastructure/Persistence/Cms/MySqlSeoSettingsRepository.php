<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\SeoSettingsRepository;
use App\Domain\Seo\SeoSettings;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;
use JsonException;

/** Ajustes SEO (`seo_settings`): una fila por clave con su valor JSON; lo que no esté guardado sale con el valor de fábrica. */
final class MySqlSeoSettingsRepository implements SeoSettingsRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function load(): SeoSettings
    {
        $stored = [];
        foreach ($this->db->table('seo_settings')->get(['setting_key', 'value']) as $row) {
            try {
                $stored[(string) $row->setting_key] = json_decode((string) $row->value, true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                // Un valor dañado se ignora: queda el de fábrica.
            }
        }

        return SeoSettings::fromStored($stored);
    }

    public function save(SeoSettings $settings, ?string $actorId, DateTimeImmutable $now): void
    {
        foreach ($settings->toMap() as $key => $value) {
            $this->db->table('seo_settings')->updateOrInsert(
                ['setting_key' => $key],
                ['value' => Sql::json($value), 'updated_by' => $actorId, 'updated_at' => Sql::dateTime($now)],
            );
        }
    }
}
