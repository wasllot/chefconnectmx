<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\CmsTemplateRepository;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaRepository;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/** Borra una plantilla de página (las de fábrica no: `409 builtin_template`). Las páginas creadas con ella no cambian. */
final class DeleteTemplate
{
    public function __construct(
        private readonly CmsTemplateRepository $templates,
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
            $template = $this->templates->find($input->id);
            if ($template === null) {
                return CmsError::notFound('La plantilla no existe');
            }
            if ($template->isBuiltin) {
                return CmsError::conflict('builtin_template', 'Las plantillas de fábrica no se pueden borrar');
            }
            $this->media->replaceUsages('template', $input->id, []);
            $this->templates->delete($input->id);

            return Result::ok(null);
        });
    }
}
