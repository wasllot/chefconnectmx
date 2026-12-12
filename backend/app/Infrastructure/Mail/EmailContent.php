<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail;

/** Contenido estructurado de un correo (`EmailContent` del TS); `EmailTemplate::render` lo convierte en texto y HTML. */
final readonly class EmailContent
{
    /**
     * @param  list<string>  $paragraphs
     * @param  list<EmailDetail>|null  $details  `null` = sin tabla de detalles.
     */
    public function __construct(
        public string $subject,
        public string $greeting,
        public array $paragraphs,
        public ?array $details = null,
        public ?EmailAction $cta = null,
        public ?string $footnote = null,
    ) {}
}
