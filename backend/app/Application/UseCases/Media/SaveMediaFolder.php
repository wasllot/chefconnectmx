<?php

declare(strict_types=1);

namespace App\Application\UseCases\Media;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaFolderRepository;
use App\Application\Ports\IdGenerator;
use App\Application\UseCases\Cms\CmsAccess;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\Media\MediaFolder;
use App\Domain\Cms\Media\MediaRules;
use App\Domain\Shared\Result;

/** Crea, renombra o mueve una carpeta de medios (sin ciclos: una carpeta no puede quedar dentro de sí misma). */
final class SaveMediaFolder
{
    private const MAX_DEPTH = 10;

    public function __construct(
        private readonly MediaFolderRepository $folders,
        private readonly CmsTransaction $transaction,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {}

    /** @return Result<MediaFolder> */
    public function execute(SaveMediaFolderInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }

        return $this->transaction->run(function () use ($input): Result {
            $existing = null;
            if ($input->id !== null) {
                $existing = $this->folders->find($input->id);
                if ($existing === null) {
                    return CmsError::notFound('La carpeta no existe');
                }
            }
            $name = MediaRules::folderName($input->name ?? $existing->name ?? '');
            if ($name->isErr()) {
                return $name;
            }
            $parentId = $input->changeParent ? $input->parentId : $existing?->parentId;
            $parent = $this->checkParent($parentId, $input->id);
            if ($parent->isErr()) {
                return $parent;
            }

            $now = $this->clock->now();
            if ($existing === null) {
                $folder = new MediaFolder($this->ids->uuid(), $parentId, $name->value(), $now, $now);
                $this->folders->insert($folder);
            } else {
                $folder = $existing->withChanges($name->value(), $parentId, $now);
                $this->folders->update($folder);
            }

            return Result::ok($folder);
        });
    }

    /** @return Result<null> */
    private function checkParent(?string $parentId, ?string $selfId): Result
    {
        $current = $parentId === null ? null : $this->folders->find($parentId);
        if ($parentId !== null && $current === null) {
            return CmsError::invalid('parentId', 'La carpeta madre no existe', 'unknown_folder');
        }
        for ($depth = 0; $current !== null; $depth++) {
            if ($current->id === $selfId || $depth >= self::MAX_DEPTH) {
                return CmsError::invalid('parentId', 'Una carpeta no puede quedar dentro de sí misma', 'folder_cycle');
            }
            $current = $current->parentId === null ? null : $this->folders->find($current->parentId);
        }

        return Result::ok(null);
    }
}
