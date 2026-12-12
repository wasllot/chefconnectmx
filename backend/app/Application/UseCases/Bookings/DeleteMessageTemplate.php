<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;
use App\Application\Ports\MessageTemplateRepository;
use App\Application\UseCases\Bookings\Support\MessageTemplateAccess;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/** `DELETE /ally/message-templates/{id}` (A-02): borra una plantilla del aliado de la sesión (la de otro no existe). */
final readonly class DeleteMessageTemplate
{
    public function __construct(
        private MessageTemplateAccess $access,
        private MessageTemplateRepository $templates,
    ) {}

    /** @return Result<null> */
    public function execute(Actor $actor, string $templateId): Result
    {
        $ally = $this->access->allyIdOf($actor);
        if ($ally->isErr()) {
            return $ally;
        }

        return $this->templates->delete($ally->value(), $templateId)
            ? Result::ok(null)
            : Result::fail(ErrorCode::NotFound, 'La plantilla no existe');
    }
}
