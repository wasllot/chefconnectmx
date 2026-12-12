<?php

declare(strict_types=1);

namespace App\Application\UseCases\Moderation;

use App\Application\Actor;

/** Revisión de una solicitud de alta (`ReviewAllyApplicationInput` del TS). */
final readonly class ReviewAllyApplicationInput
{
    /**
     * @param  ?string  $note  Obligatoria al rechazar: se le comunica al aliado.
     */
    public function __construct(
        public string $allyId,
        public Actor $actor,
        public ApplicationDecision $decision,
        public ?string $note = null,
    ) {}
}
