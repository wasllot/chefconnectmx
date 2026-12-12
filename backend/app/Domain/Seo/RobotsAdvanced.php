<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/** Directivas avanzadas de robots (§3.5.1): `noarchive`, `nosnippet`, `noimageindex`, `max-snippet`, `max-image-preview`, `max-video-preview`. */
final readonly class RobotsAdvanced
{
    public const IMAGE_PREVIEW_SIZES = ['none', 'standard', 'large'];

    private const KEYS = ['noarchive', 'nosnippet', 'noimageindex', 'maxSnippet', 'maxImagePreview', 'maxVideoPreview'];

    public function __construct(
        public bool $noarchive = false,
        public bool $nosnippet = false,
        public bool $noimageindex = false,
        public ?int $maxSnippet = null,
        public ?string $maxImagePreview = null,
        public ?int $maxVideoPreview = null,
    ) {}

    /**
     * @param  array<mixed>  $data
     * @return Result<self>
     */
    public static function fromArray(array $data): Result
    {
        foreach (array_keys($data) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                return CmsError::invalid('robotsAdvanced', "Directiva de robots desconocida: {$key}", 'invalid_robots');
            }
        }
        foreach (['noarchive', 'nosnippet', 'noimageindex'] as $flag) {
            if (array_key_exists($flag, $data) && ! is_bool($data[$flag])) {
                return CmsError::invalid('robotsAdvanced', "\"{$flag}\" debe ser verdadero o falso", 'invalid_robots');
            }
        }
        foreach (['maxSnippet', 'maxVideoPreview'] as $number) {
            if (isset($data[$number]) && (! is_int($data[$number]) || $data[$number] < -1)) {
                return CmsError::invalid('robotsAdvanced', "\"{$number}\" debe ser un entero ≥ -1", 'invalid_robots');
            }
        }
        $preview = $data['maxImagePreview'] ?? null;
        if ($preview !== null && ! in_array($preview, self::IMAGE_PREVIEW_SIZES, true)) {
            return CmsError::invalid('robotsAdvanced', '"maxImagePreview" debe ser none, standard o large', 'invalid_robots');
        }

        return Result::ok(self::fromStored($data));
    }

    /**
     * Lectura tolerante (de la base de datos).
     *
     * @param  array<mixed>  $data
     */
    public static function fromStored(array $data): self
    {
        $preview = $data['maxImagePreview'] ?? null;

        return new self(
            noarchive: ($data['noarchive'] ?? false) === true,
            nosnippet: ($data['nosnippet'] ?? false) === true,
            noimageindex: ($data['noimageindex'] ?? false) === true,
            maxSnippet: is_int($data['maxSnippet'] ?? null) ? $data['maxSnippet'] : null,
            maxImagePreview: is_string($preview) && in_array($preview, self::IMAGE_PREVIEW_SIZES, true) ? $preview : null,
            maxVideoPreview: is_int($data['maxVideoPreview'] ?? null) ? $data['maxVideoPreview'] : null,
        );
    }

    /** @return array{noarchive: bool, nosnippet: bool, noimageindex: bool, maxSnippet: ?int, maxImagePreview: ?string, maxVideoPreview: ?int} */
    public function toArray(): array
    {
        return [
            'noarchive' => $this->noarchive,
            'nosnippet' => $this->nosnippet,
            'noimageindex' => $this->noimageindex,
            'maxSnippet' => $this->maxSnippet,
            'maxImagePreview' => $this->maxImagePreview,
            'maxVideoPreview' => $this->maxVideoPreview,
        ];
    }

    /**
     * Directivas en el formato de la etiqueta `robots` (`noarchive`, `max-image-preview:large`…).
     *
     * @return list<string>
     */
    public function directives(): array
    {
        $directives = [];
        foreach (['noarchive' => $this->noarchive, 'nosnippet' => $this->nosnippet, 'noimageindex' => $this->noimageindex] as $name => $on) {
            if ($on) {
                $directives[] = $name;
            }
        }
        if ($this->maxSnippet !== null) {
            $directives[] = "max-snippet:{$this->maxSnippet}";
        }
        if ($this->maxImagePreview !== null) {
            $directives[] = "max-image-preview:{$this->maxImagePreview}";
        }
        if ($this->maxVideoPreview !== null) {
            $directives[] = "max-video-preview:{$this->maxVideoPreview}";
        }

        return $directives;
    }
}
