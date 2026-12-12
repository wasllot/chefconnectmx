<?php

declare(strict_types=1);

namespace App\Application\UseCases\Media;

use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaFolderRepository;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\CmsActionInput;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/** Borra una carpeta vacía (sin medios ni subcarpetas; si no: `409 folder_not_empty`). */
final class DeleteMediaFolder
{
    public function __construct(
        private readonly MediaFolderRepository $folders,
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
            if ($this->folders->find($input->id) === null) {
                return CmsError::notFound('La carpeta no existe');
            }
            if ($this->folders->childCount($input->id) > 0 || $this->folders->assetCount($input->id) > 0) {
                return CmsError::conflict('folder_not_empty', 'La carpeta tiene medios o subcarpetas; vacíala antes de borrarla');
            }
            $this->folders->delete($input->id);

            return Result::ok(null);
        });
    }
}
