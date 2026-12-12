<?php

declare(strict_types=1);

namespace App\Domain\Cms;

use App\Domain\Shared\Result;
use DateTimeImmutable;

/**
 * Cuándo se publica y despublica una página. Una fecha de publicación pasada (o ahora) significa "publicar ya"; una futura,
 * programar. La despublicación debe quedar después de la publicación y nada se programa a más de 2 años.
 */
final readonly class PublishPlan
{
    private const MAX_AHEAD = '+2 years';

    private function __construct(
        /** null = publicar ya. */
        public ?DateTimeImmutable $publishAt,
        public ?DateTimeImmutable $unpublishAt,
    ) {}

    /** @return Result<self> */
    public static function decide(DateTimeImmutable $now, ?DateTimeImmutable $publishAt, ?DateTimeImmutable $unpublishAt): Result
    {
        $limit = $now->modify(self::MAX_AHEAD);
        $publishAt = $publishAt !== null && $publishAt > $now ? $publishAt : null;
        if (($publishAt !== null && $publishAt > $limit) || ($unpublishAt !== null && $unpublishAt > $limit)) {
            return CmsError::invalid('publishAt', 'No se puede programar a más de 2 años', 'schedule_too_far');
        }
        if ($unpublishAt !== null && $unpublishAt <= ($publishAt ?? $now)) {
            return CmsError::invalid('unpublishAt', 'La despublicación debe ser posterior a la publicación', 'invalid_schedule');
        }

        return Result::ok(new self($publishAt, $unpublishAt));
    }

    public function isImmediate(): bool
    {
        return $this->publishAt === null;
    }
}
