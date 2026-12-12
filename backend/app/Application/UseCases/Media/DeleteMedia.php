<?php

declare(strict_types=1);

namespace App\Application\UseCases\Media;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\MediaUsageRef;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/**
 * Borra (de forma lógica) un medio que nada usa. Si una página (borrador o publicada), bloque, plantilla, global o metadato SEO
 * lo usa: `409 media_in_use` con la lista en `details.usages`. Los archivos se conservan (enlaces ya cacheados no se rompen).
 */
final class DeleteMedia
{
    public function __construct(
        private readonly MediaRepository $media,
        private readonly CmsTransaction $transaction,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {}

    /** @return Result<null> */
    public function execute(CmsActionInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }

        return $this->transaction->run(function () use ($input): Result {
            $asset = $this->media->find($input->id);
            if ($asset === null) {
                return CmsError::notFound('El medio no existe');
            }
            $usages = $this->media->usages($asset->id);
            if ($usages !== []) {
                return CmsError::conflict('media_in_use', 'El medio está en uso; quítalo de donde aparece antes de borrarlo', [
                    'usages' => array_map(static fn (MediaUsageRef $u): array => ['entityType' => $u->entityType, 'entityId' => $u->entityId, 'label' => $u->label], $usages),
                ]);
            }
            $this->media->softDelete($asset->id, $this->clock->now());
            $this->audit->record(new AuditEntry($input->actor->userId, 'cms.media.deleted', 'media', $asset->id, ['path' => $asset->path]));

            return Result::ok(null);
        });
    }
}
