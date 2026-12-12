<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Plantilla de mensaje del aliado para responder solicitudes (A-02), ya validada: nombre de 1 a 80 caracteres, mensaje en
 * español y/o inglés (al menos uno, hasta 500 caracteres cada uno) y un motivo de rechazo sugerido opcional.
 */
final readonly class MessageTemplateDraft
{
    public const NAME_MAX = 80;

    public const BODY_MAX = 500;

    /** Máximo de plantillas por aliado. */
    public const LIMIT = 20;

    private function __construct(
        public string $name,
        public ?RejectionCode $reasonCode,
        public LocalizedText $body,
    ) {}

    /** @return Result<MessageTemplateDraft> */
    public static function create(string $name, ?RejectionCode $reasonCode, string $bodyEs, string $bodyEn): Result
    {
        $name = Text::trim($name);
        $bodyEs = Text::trim($bodyEs);
        $bodyEn = Text::trim($bodyEn);

        if ($name === '' || mb_strlen($name) > self::NAME_MAX) {
            return Result::fail(ErrorCode::ValidationFailed, 'El nombre de la plantilla debe tener de 1 a 80 caracteres', ['field' => 'name']);
        }
        if ($bodyEs === '' && $bodyEn === '') {
            return Result::fail(ErrorCode::ValidationFailed, 'Escribe el mensaje al menos en un idioma', ['field' => 'body']);
        }
        if (mb_strlen($bodyEs) > self::BODY_MAX || mb_strlen($bodyEn) > self::BODY_MAX) {
            return Result::fail(ErrorCode::ValidationFailed, 'El mensaje no puede pasar de 500 caracteres', ['field' => 'body']);
        }

        return Result::ok(new self($name, $reasonCode, new LocalizedText($bodyEs, $bodyEn)));
    }
}
