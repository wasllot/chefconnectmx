<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Actor;

/**
 * `PUT /admin/cms/pages/{id}/draft`: el sobre completo (`{ schema, puck, editor }`), la versión sobre la que se trabajó (0 si la
 * página no tenía ninguna) y si es un autoguardado (se conservan los últimos 50) o un guardado manual.
 */
final readonly class SaveDraftInput
{
    public function __construct(
        public Actor $actor,
        public string $pageId,
        public mixed $content,
        public int $baseVersionNo,
        public bool $autosave,
        public ?string $note = null,
    ) {}
}
