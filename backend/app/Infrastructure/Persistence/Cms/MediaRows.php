<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Cms\Media\MediaFolder;
use App\Domain\Cms\Media\MediaType;
use App\Domain\Cms\Media\MediaVariant;
use App\Domain\Shared\LocalizedText;
use App\Infrastructure\Persistence\Support\Sql;
use stdClass;

/** Conversión entre filas de `media_assets`/`media_folders` y las entidades del dominio. */
final class MediaRows
{
    public static function asset(stdClass $row): MediaAsset
    {
        $variants = [];
        foreach (Sql::map($row->variants) ?? [] as $variant) {
            if (is_array($variant)) {
                $variants[] = MediaVariant::fromArray($variant);
            }
        }

        return new MediaAsset(
            id: (string) $row->id,
            folderId: CmsRows::text($row->folder_id),
            disk: (string) $row->disk,
            path: (string) $row->path,
            originalName: (string) $row->original_name,
            type: MediaType::from((string) $row->mime),
            sizeBytes: (int) $row->size_bytes,
            width: $row->width === null ? null : (int) $row->width,
            height: $row->height === null ? null : (int) $row->height,
            sha256: (string) $row->sha256,
            alt: self::text($row->alt),
            title: self::text($row->title),
            caption: self::text($row->caption),
            focalX: (int) $row->focal_x,
            focalY: (int) $row->focal_y,
            variants: $variants,
            dominantColor: CmsRows::text($row->dominant_color),
            uploadedBy: CmsRows::text($row->uploaded_by),
            createdAt: Sql::requireDate($row->created_at),
            updatedAt: Sql::requireDate($row->updated_at),
            deletedAt: Sql::toDate($row->deleted_at),
        );
    }

    /** @return array<string, mixed> */
    public static function assetColumns(MediaAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'folder_id' => $asset->folderId,
            'disk' => $asset->disk,
            'path' => $asset->path,
            'original_name' => $asset->originalName,
            'mime' => $asset->type->value,
            'size_bytes' => $asset->sizeBytes,
            'width' => $asset->width,
            'height' => $asset->height,
            'sha256' => $asset->sha256,
            'alt' => Sql::json($asset->alt->toArray()),
            'title' => Sql::json($asset->title->toArray()),
            'caption' => Sql::json($asset->caption->toArray()),
            'focal_x' => $asset->focalX,
            'focal_y' => $asset->focalY,
            'variants' => Sql::json(array_map(static fn (MediaVariant $v): array => $v->toArray(), $asset->variants)),
            'dominant_color' => $asset->dominantColor,
            'uploaded_by' => $asset->uploadedBy,
            'created_at' => Sql::dateTime($asset->createdAt),
            'updated_at' => Sql::dateTime($asset->updatedAt),
            'deleted_at' => Sql::dateTimeOrNull($asset->deletedAt),
        ];
    }

    public static function folder(stdClass $row): MediaFolder
    {
        return new MediaFolder(
            id: (string) $row->id,
            parentId: CmsRows::text($row->parent_id),
            name: (string) $row->name,
            createdAt: Sql::requireDate($row->created_at),
            updatedAt: Sql::requireDate($row->updated_at),
        );
    }

    private static function text(mixed $value): LocalizedText
    {
        $map = Sql::map($value) ?? [];

        return new LocalizedText(is_string($map['es'] ?? null) ? $map['es'] : '', is_string($map['en'] ?? null) ? $map['en'] : '');
    }
}
