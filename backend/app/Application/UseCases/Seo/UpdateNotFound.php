<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\NotFoundLog;
use App\Application\UseCases\Cms\CmsAccess;
use App\Domain\Cms\CmsError;
use App\Domain\Seo\NotFound\NotFoundStatus;
use App\Domain\Shared\Result;

/** Cambia el estado de una ruta 404 (`ignored` u `open`); `redirected` solo se pone al crear su redirección. */
final class UpdateNotFound
{
    public function __construct(private readonly NotFoundLog $log) {}

    /** @return Result<null> */
    public function execute(UpdateNotFoundInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        if ($input->status === NotFoundStatus::Redirected) {
            return CmsError::invalid('status', 'Para redirigir usa "crear redirección"', 'invalid_status');
        }
        $entry = $this->log->find($input->id);
        if ($entry === null) {
            return CmsError::notFound('Esa ruta no está en el registro de 404');
        }
        $this->log->setStatus($entry->id, $input->status, $input->status === NotFoundStatus::Open ? null : $entry->redirectId);

        return Result::ok(null);
    }
}
