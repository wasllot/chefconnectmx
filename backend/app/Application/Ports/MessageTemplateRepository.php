<?php

declare(strict_types=1);

namespace App\Application\Ports;

use App\Domain\Booking\MessageTemplateDraft;
use DateTimeImmutable;

/** Plantillas de mensaje de cada aliado (A-02). Siempre acotadas a un aliado: nunca se lee ni se escribe la de otro. */
interface MessageTemplateRepository
{
    /**
     * Plantillas del aliado, por nombre.
     *
     * @return list<StoredMessageTemplate>
     */
    public function listForAlly(string $allyId): array;

    public function find(string $allyId, string $templateId): ?StoredMessageTemplate;

    public function countForAlly(string $allyId): int;

    public function insert(string $allyId, string $templateId, MessageTemplateDraft $draft, DateTimeImmutable $now): void;

    /** `false` si la plantilla no existe o no es de ese aliado. */
    public function update(string $allyId, string $templateId, MessageTemplateDraft $draft, DateTimeImmutable $now): bool;

    /** `false` si la plantilla no existe o no es de ese aliado. */
    public function delete(string $allyId, string $templateId): bool;
}
