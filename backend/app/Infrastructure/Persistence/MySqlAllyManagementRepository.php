<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\AllyAccount;
use App\Application\Ports\AllyManagementRepository;
use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\NewAllyApplication;
use App\Application\Ports\NewAllyDocument;
use App\Application\UserRole;
use App\Domain\Ally\AllyStatus;
use App\Domain\Ally\AllyType;
use App\Infrastructure\Persistence\Support\SensitiveDataCipher;
use App\Infrastructure\Persistence\Support\Sql;
use DateTimeImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Aliados desde la administración: solicitudes de alta (con CURP y RFC CIFRADOS en `ally_private_details`), cambios de
 * estatus, publicación y avisos por contratación externa.
 */
final class MySqlAllyManagementRepository implements AllyManagementRepository
{
    public function __construct(
        private readonly ConnectionInterface $db,
        private readonly Clock $clock,
        private readonly IdGenerator $ids,
        private readonly SensitiveDataCipher $cipher,
    ) {}

    public function findByUserId(string $userId): ?AllyAccount
    {
        return $this->find('user_id', $userId);
    }

    public function findById(string $allyId): ?AllyAccount
    {
        return $this->find('id', $allyId);
    }

    public function slugExists(string $slug): bool
    {
        return $this->db->table('ally_profiles')->where('slug', $slug)->exists();
    }

    public function createApplication(NewAllyApplication $application): void
    {
        $this->db->transaction(function () use ($application): void {
            $now = $this->now();
            $this->db->table('ally_profiles')->insert([
                'id' => $application->allyId,
                'user_id' => $application->userId,
                'type' => $application->type->value,
                'slug' => $application->slug,
                'display_name' => $application->displayName,
                'headline_es' => '',
                'headline_en' => '',
                'bio_es' => '',
                'bio_en' => '',
                'experience_years' => $application->experienceYears,
                'languages' => Sql::json(array_values($application->languages)),
                'transport' => $application->transport,
                'certifications' => $application->certifications,
                'special_conditions' => null,
                'avatar_path' => null,
                'gallery_paths' => Sql::json([]),
                'status' => AllyStatus::Pending->value,
                'approved_at' => null,
                'published_at' => null,
                'review_note' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->writePrivateDetailsAndDocuments($application, $now);
        });
    }

    public function resubmitApplication(NewAllyApplication $application): void
    {
        $this->db->transaction(function () use ($application): void {
            $now = $this->now();
            $this->db->table('ally_profiles')->where('id', $application->allyId)->update([
                'type' => $application->type->value,
                'display_name' => $application->displayName,
                'experience_years' => $application->experienceYears,
                'languages' => Sql::json(array_values($application->languages)),
                'transport' => $application->transport,
                'certifications' => $application->certifications,
                'status' => AllyStatus::Pending->value,
                'review_note' => null,
                'updated_at' => $now,
            ]);
            // Los documentos se reemplazan, no se acumulan.
            $this->db->table('ally_documents')->where('ally_id', $application->allyId)->delete();
            $this->writePrivateDetailsAndDocuments($application, $now);
        });
    }

    public function setStatus(string $allyId, AllyStatus $status, ?string $reviewNote, DateTimeImmutable $now): void
    {
        $at = Sql::dateTime($now);
        $changes = ['status' => $status->value, 'review_note' => $reviewNote, 'updated_at' => $at];
        // Rechazar o dar de baja despublica el perfil; ocultarlo (moderación) conserva la decisión de publicación del aliado
        // para cuando se vuelva a mostrar. Aprobar no toca la publicación.
        if ($status !== AllyStatus::Approved && $status !== AllyStatus::Hidden) {
            $changes['published_at'] = null;
        }
        $this->db->table('ally_profiles')->where('id', $allyId)->update($changes);

        if ($status === AllyStatus::Approved) {
            // Aprobar fija la fecha de la PRIMERA aprobación (`coalesce(approved_at, now)` del sistema anterior).
            $this->db->table('ally_profiles')
                ->where('id', $allyId)
                ->whereNull('approved_at')
                ->update(['approved_at' => $at]);
        }
    }

    public function setUserRole(string $userId, UserRole $role): void
    {
        $this->db->table('users')->where('id', $userId)->update([
            'role' => $role->value,
            'updated_at' => $this->now(),
        ]);
    }

    public function setPublished(string $allyId, ?DateTimeImmutable $publishedAt): void
    {
        $this->db->table('ally_profiles')->where('id', $allyId)->update([
            'published_at' => Sql::dateTimeOrNull($publishedAt),
            'updated_at' => $this->now(),
        ]);
    }

    public function addWarning(string $allyId, string $reason, string $registeredBy): int
    {
        $this->db->table('ally_warnings')->insert([
            'id' => $this->ids->uuid(),
            'ally_id' => $allyId,
            'reason' => $reason,
            'registered_by' => $registeredBy,
            'created_at' => $this->now(),
        ]);

        return $this->countWarnings($allyId);
    }

    public function countWarnings(string $allyId): int
    {
        return $this->db->table('ally_warnings')->where('ally_id', $allyId)->count();
    }

    /** CURP y RFC (cifrados) y los documentos de la solicitud. La CLABE, si ya existía, se conserva. */
    private function writePrivateDetailsAndDocuments(NewAllyApplication $application, string $now): void
    {
        $this->db->table('ally_private_details')->upsert(
            [[
                'ally_id' => $application->allyId,
                'curp' => $this->cipher->encrypt($application->curp),
                'rfc' => $this->cipher->encrypt($application->rfc),
                'clabe' => null,
                'updated_at' => $now,
            ]],
            ['ally_id'],
            ['curp', 'rfc', 'updated_at'],
        );

        if ($application->documents === []) {
            return;
        }
        $this->db->table('ally_documents')->insert(array_map(fn (NewAllyDocument $document): array => [
            'id' => $this->ids->uuid(),
            'ally_id' => $application->allyId,
            'type' => $document->type->value,
            'storage_path' => $document->storagePath,
            'file_name' => $document->fileName,
            'review_status' => 'pending',
            'created_at' => $now,
        ], array_values($application->documents)));
    }

    private function find(string $column, string $value): ?AllyAccount
    {
        $row = $this->db->table('ally_profiles')
            ->select(['id', 'user_id', 'display_name', 'slug', 'type', 'status', 'published_at'])
            ->where($column, $value)
            ->first();
        if ($row === null) {
            return null;
        }

        return new AllyAccount(
            id: (string) $row->id,
            userId: (string) $row->user_id,
            displayName: (string) $row->display_name,
            slug: (string) $row->slug,
            type: AllyType::from((string) $row->type),
            status: AllyStatus::from((string) $row->status),
            publishedAt: Sql::toDate($row->published_at),
        );
    }

    private function now(): string
    {
        return Sql::dateTime($this->clock->now());
    }
}
