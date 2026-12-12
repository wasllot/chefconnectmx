<?php

declare(strict_types=1);

namespace App\Application\UseCases\Bookings;

use App\Application\Actor;
use App\Application\Ports\MessageTemplateRepository;
use App\Application\Ports\StoredMessageTemplate;
use App\Application\UseCases\Bookings\Support\MessageTemplateAccess;
use App\Domain\Shared\Result;

/** `GET /ally/message-templates`: las plantillas de mensaje del aliado, por nombre (A-02). */
final readonly class ListMessageTemplates
{
    public function __construct(
        private MessageTemplateAccess $access,
        private MessageTemplateRepository $templates,
    ) {}

    /** @return Result<list<StoredMessageTemplate>> */
    public function execute(Actor $actor): Result
    {
        return $this->access->allyIdOf($actor)->map(fn (string $allyId): array => $this->templates->listForAlly($allyId));
    }
}
