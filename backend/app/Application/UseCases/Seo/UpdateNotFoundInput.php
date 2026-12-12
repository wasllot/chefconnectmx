<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Actor;
use App\Domain\Seo\NotFound\NotFoundStatus;

/** `PATCH /admin/seo/not-found/{id}`: marcar como ignorada (o volver a abrir). */
final readonly class UpdateNotFoundInput
{
    public function __construct(
        public Actor $actor,
        public int $id,
        public NotFoundStatus $status,
    ) {}
}
