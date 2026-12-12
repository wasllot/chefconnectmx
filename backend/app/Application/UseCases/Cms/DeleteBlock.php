<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\CmsBlockRepository;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaRepository;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/** Borra un bloque reutilizable que ninguna página usa (si alguna lo usa: `409 block_in_use`). */
final class DeleteBlock
{
    public function __construct(
        private readonly CmsBlockRepository $blocks,
        private readonly MediaRepository $media,
        private readonly CmsTransaction $transaction,
    ) {}

    /** @return Result<null> */
    public function execute(CmsActionInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }

        return $this->transaction->run(function () use ($input): Result {
            if ($this->blocks->find($input->id) === null) {
                return CmsError::notFound('El bloque no existe');
            }
            if ($this->blocks->isInUse($input->id)) {
                return CmsError::conflict('block_in_use', 'El bloque se usa en alguna página; quítalo de ellas antes de borrarlo');
            }
            $this->media->replaceUsages('block', $input->id, []);
            $this->blocks->delete($input->id);

            return Result::ok(null);
        });
    }
}
