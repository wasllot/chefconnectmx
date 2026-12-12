<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Ports\Clock;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\MessageTemplateRepository;
use App\Application\UseCases\Bookings\Support\MessageTemplateAccess;
use App\Domain\Booking\MessageTemplateDraft;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;

/**
 * `POST /ally/message-templates` y `PUT /ally/message-templates/{id}` (A-02): valida la plantilla (`MessageTemplateDraft`) y la
 * guarda para el aliado de la sesión. Máximo `MessageTemplateDraft::LIMIT` por aliado; la de otro aliado no existe (`not_found`).
 */
final readonly class SaveMessageTemplate
{
    public function __construct(
        private MessageTemplateAccess $access,
        private MessageTemplateRepository $templates,
        private IdGenerator $ids,
        private Clock $clock,
    ) {}

    /** @return Result<string> El id de la plantilla. */
    public function execute(SaveMessageTemplateInput $input): Result
    {
        $ally = $this->access->allyIdOf($input->actor);
        if ($ally->isErr()) {
            return $ally;
        }
        $allyId = $ally->value();

        $draft = MessageTemplateDraft::create($input->name, $input->reasonCode, $input->bodyEs, $input->bodyEn);
        if ($draft->isErr()) {
            return $draft;
        }
        $now = $this->clock->now();

        if ($input->templateId !== null) {
            return $this->templates->update($allyId, $input->templateId, $draft->value(), $now)
                ? Result::ok($input->templateId)
                : Result::fail(ErrorCode::NotFound, 'La plantilla no existe');
        }

        if ($this->templates->countForAlly($allyId) >= MessageTemplateDraft::LIMIT) {
            return Result::fail(
                ErrorCode::ValidationFailed,
                'Llegaste al máximo de '.MessageTemplateDraft::LIMIT.' plantillas',
                ['field' => 'templates', 'limit' => MessageTemplateDraft::LIMIT],
            );
        }
        $id = $this->ids->uuid();
        $this->templates->insert($allyId, $id, $draft->value(), $now);

        return Result::ok($id);
    }
}
