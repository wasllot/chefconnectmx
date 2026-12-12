<?php

declare(strict_types=1);

namespace App\Domain\Seo\Redirects;

use App\Domain\Shared\Locale;
use DateTimeImmutable;

/** Una redirección (tabla `redirects`). Ver `RedirectMatchType` para cómo compara y `RedirectRules` para la normalización. */
final readonly class RedirectRule
{
    public function __construct(
        public string $id,
        public string $sourcePath,
        public RedirectMatchType $matchType,
        public string $target,
        public int $statusCode,
        public bool $preserveQuery,
        public bool $isActive,
        public RedirectOrigin $origin,
        public ?Locale $locale,
        public int $hits,
        public ?DateTimeImmutable $lastHitAt,
        public ?string $note,
        public ?string $createdBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {}

    public function isGone(): bool
    {
        return in_array($this->statusCode, RedirectRules::GONE_CODES, true);
    }

    /**
     * Destino para la ruta (ya normalizada), o null si la regla no aplica. Para 410/451 devuelve `''`.
     */
    public function apply(string $path): ?string
    {
        if ($this->matchType === RedirectMatchType::Exact) {
            return $path === $this->sourcePath ? $this->target : null;
        }

        if ($this->matchType === RedirectMatchType::Prefix) {
            if ($path !== $this->sourcePath && ! str_starts_with($path, $this->sourcePath.'/')) {
                return null;
            }
            if ($this->isGone()) {
                return '';
            }
            $rest = substr($path, strlen($this->sourcePath));
            $parts = explode('?', $this->target, 2);

            return rtrim($parts[0], '/').$rest.(isset($parts[1]) ? '?'.$parts[1] : '');
        }

        if (@preg_match(RedirectRules::compile($this->sourcePath), $path, $groups) !== 1) {
            return null;
        }

        return $this->isGone() ? '' : (string) preg_replace_callback(
            '/\$(\d)/',
            static fn (array $m): string => $groups[(int) $m[1]] ?? '',
            $this->target,
        );
    }

    /**
     * @param  array{sourcePath?: string, matchType?: RedirectMatchType, target?: string, statusCode?: int, preserveQuery?: bool, isActive?: bool, locale?: ?Locale, note?: ?string, updatedAt?: DateTimeImmutable}  $c
     */
    public function with(array $c): self
    {
        return new self(
            id: $this->id,
            sourcePath: $c['sourcePath'] ?? $this->sourcePath,
            matchType: $c['matchType'] ?? $this->matchType,
            target: $c['target'] ?? $this->target,
            statusCode: $c['statusCode'] ?? $this->statusCode,
            preserveQuery: $c['preserveQuery'] ?? $this->preserveQuery,
            isActive: $c['isActive'] ?? $this->isActive,
            origin: $this->origin,
            locale: array_key_exists('locale', $c) ? $c['locale'] : $this->locale,
            hits: $this->hits,
            lastHitAt: $this->lastHitAt,
            note: array_key_exists('note', $c) ? $c['note'] : $this->note,
            createdBy: $this->createdBy,
            createdAt: $this->createdAt,
            updatedAt: $c['updatedAt'] ?? $this->updatedAt,
        );
    }
}
