<?php

declare(strict_types=1);

namespace App\Http\Presenters\Cms;

use App\Application\Ports\Cms\MediaFolderRow;
use App\Application\Ports\Cms\MediaListItem;
use App\Application\Ports\Cms\MediaUsageRef;
use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Cms\Media\MediaFolder;
use App\Domain\Cms\Media\MediaVariant;
use App\Http\Presenters\Json;

/**
 * JSON de la biblioteca de medios. Las rutas (`path` y las de `variants`) son relativas al disco público: el front arma la URL
 * con `mediaBaseUrl` de `GET /meta` (`{mediaBaseUrl}/{path}`), como el resto de las fotos de la API.
 */
final class MediaPresenter
{
    /** @return array<string, mixed> */
    public static function asset(MediaAsset $asset, ?int $usageCount = null): array
    {
        return [
            'id' => $asset->id,
            'folderId' => $asset->folderId,
            'disk' => $asset->disk,
            'path' => $asset->path,
            'originalName' => $asset->originalName,
            'mime' => $asset->type->value,
            'kind' => $asset->isImage() ? 'image' : 'pdf',
            'sizeBytes' => $asset->sizeBytes,
            'width' => $asset->width,
            'height' => $asset->height,
            'sha256' => $asset->sha256,
            'alt' => Json::text($asset->alt),
            'title' => Json::text($asset->title),
            'caption' => Json::text($asset->caption),
            'focalX' => $asset->focalX,
            'focalY' => $asset->focalY,
            'variants' => self::variants($asset),
            'dominantColor' => $asset->dominantColor,
            'uploadedBy' => $asset->uploadedBy,
            'createdAt' => Json::date($asset->createdAt),
            'updatedAt' => Json::date($asset->updatedAt),
            'usageCount' => $usageCount,
        ];
    }

    /** @return array<string, mixed> */
    public static function item(MediaListItem $item): array
    {
        return self::asset($item->asset, $item->usageCount);
    }

    /**
     * Lo que necesita el front para pintar un medio referido por `mediaId` en el contenido.
     *
     * @return array<string, mixed>
     */
    public static function ref(MediaAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'path' => $asset->path,
            'mime' => $asset->type->value,
            'width' => $asset->width,
            'height' => $asset->height,
            'alt' => Json::text($asset->alt),
            'caption' => Json::text($asset->caption),
            'focalX' => $asset->focalX,
            'focalY' => $asset->focalY,
            'dominantColor' => $asset->dominantColor,
            'variants' => self::variants($asset),
        ];
    }

    /** @return array{entityType: string, entityId: string, label: string} */
    public static function usage(MediaUsageRef $usage): array
    {
        return ['entityType' => $usage->entityType, 'entityId' => $usage->entityId, 'label' => $usage->label];
    }

    /** @return array<string, mixed> */
    public static function folder(MediaFolder $folder, ?int $assetCount = null, ?int $childCount = null): array
    {
        return [
            'id' => $folder->id,
            'parentId' => $folder->parentId,
            'name' => $folder->name,
            'assetCount' => $assetCount,
            'childCount' => $childCount,
            'createdAt' => Json::date($folder->createdAt),
            'updatedAt' => Json::date($folder->updatedAt),
        ];
    }

    /** @return array<string, mixed> */
    public static function folderRow(MediaFolderRow $row): array
    {
        return self::folder($row->folder, $row->assetCount, $row->childCount);
    }

    /** @return list<array<string, mixed>> */
    private static function variants(MediaAsset $asset): array
    {
        return array_map(static fn (MediaVariant $v): array => $v->toArray(), $asset->variants);
    }
}
