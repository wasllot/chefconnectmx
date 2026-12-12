<?php

declare(strict_types=1);

namespace App\Domain\Cms\Media;

/** Derivado de una imagen (WebP a un ancho de la escala 640/1024/1600/2400), guardado junto al original. */
final readonly class MediaVariant
{
    public function __construct(
        public int $width,
        public int $height,
        public string $format,
        public string $path,
        public int $sizeBytes,
    ) {}

    /** @return array{width: int, height: int, format: string, path: string, sizeBytes: int} */
    public function toArray(): array
    {
        return ['width' => $this->width, 'height' => $this->height, 'format' => $this->format, 'path' => $this->path, 'sizeBytes' => $this->sizeBytes];
    }

    /** @param  array<mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(
            (int) ($data['width'] ?? 0),
            (int) ($data['height'] ?? 0),
            (string) ($data['format'] ?? 'webp'),
            (string) ($data['path'] ?? ''),
            (int) ($data['sizeBytes'] ?? 0),
        );
    }
}
