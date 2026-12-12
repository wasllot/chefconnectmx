<?php

declare(strict_types=1);

namespace App\Domain\Cms\Media;

use App\Domain\Shared\LocalizedText;
use DateTimeImmutable;

/**
 * Archivo de la biblioteca de medios (tabla `media_assets`). `path` y las rutas de los derivados son relativas al disco público
 * `ally-media`; el front arma la URL con `mediaBaseUrl` (`GET /meta`). `alt`, `title` y `caption` van por idioma.
 */
final readonly class MediaAsset
{
    /** @param  list<MediaVariant>  $variants */
    public function __construct(
        public string $id,
        public ?string $folderId,
        public string $disk,
        public string $path,
        public string $originalName,
        public MediaType $type,
        public int $sizeBytes,
        public ?int $width,
        public ?int $height,
        public string $sha256,
        public LocalizedText $alt,
        public LocalizedText $title,
        public LocalizedText $caption,
        public int $focalX,
        public int $focalY,
        public array $variants,
        public ?string $dominantColor,
        public ?string $uploadedBy,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $deletedAt,
    ) {}

    public function isImage(): bool
    {
        return $this->type->isImage();
    }

    public function withDetails(
        LocalizedText $alt,
        LocalizedText $title,
        LocalizedText $caption,
        ?string $folderId,
        int $focalX,
        int $focalY,
        DateTimeImmutable $now,
    ): self {
        return new self(
            $this->id, $folderId, $this->disk, $this->path, $this->originalName, $this->type, $this->sizeBytes, $this->width,
            $this->height, $this->sha256, $alt, $title, $caption, $focalX, $focalY, $this->variants, $this->dominantColor,
            $this->uploadedBy, $this->createdAt, $now, $this->deletedAt,
        );
    }

    /**
     * Todas las rutas de archivo del medio (original y derivados).
     *
     * @return list<string>
     */
    public function allPaths(): array
    {
        return [$this->path, ...array_map(static fn (MediaVariant $v): string => $v->path, $this->variants)];
    }
}
