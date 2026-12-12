<?php

declare(strict_types=1);

namespace App\Application\UseCases\Media;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\MediaFolderRepository;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Cms\Media\MediaRules;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Cambia `alt`, título y pie (por idioma), carpeta y punto focal de un medio. El `alt` aparece en las páginas publicadas, así
 * que se avisa al front (etiqueta `cms`).
 */
final class UpdateMedia
{
    public function __construct(
        private readonly MediaRepository $media,
        private readonly MediaFolderRepository $folders,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
    ) {}

    /** @return Result<MediaAsset> */
    public function execute(UpdateMediaInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $asset = $this->media->find($input->id);
        if ($asset === null) {
            return CmsError::notFound('El medio no existe');
        }
        $texts = [];
        foreach (['alt' => [$input->alt, $asset->alt, MediaRules::MAX_ALT], 'title' => [$input->title, $asset->title, MediaRules::MAX_TITLE], 'caption' => [$input->caption, $asset->caption, MediaRules::MAX_CAPTION]] as $field => [$new, $current, $max]) {
            $value = $new === null ? $current : new LocalizedText(Text::trim($new->es), Text::trim($new->en));
            if (mb_strlen($value->es) > $max || mb_strlen($value->en) > $max) {
                return CmsError::invalid($field, "Hasta {$max} caracteres por idioma", 'too_long');
            }
            $texts[$field] = $value;
        }
        $folderId = $asset->folderId;
        if ($input->changeFolder) {
            if ($input->folderId !== null && $this->folders->find($input->folderId) === null) {
                return CmsError::invalid('folderId', 'La carpeta no existe', 'unknown_folder');
            }
            $folderId = $input->folderId;
        }
        $focalX = MediaRules::focal($input->focalX ?? $asset->focalX, 'focalX');
        if ($focalX->isErr()) {
            return $focalX;
        }
        $focalY = MediaRules::focal($input->focalY ?? $asset->focalY, 'focalY');
        if ($focalY->isErr()) {
            return $focalY;
        }

        $updated = $asset->withDetails($texts['alt'], $texts['title'], $texts['caption'], $folderId, $focalX->value(), $focalY->value(), $this->clock->now());
        $this->media->update($updated);
        if ($this->media->usages($asset->id) !== []) {
            $this->revalidator->tags([CacheTags::CMS, CacheTags::GLOBALS]);
        }

        return Result::ok($updated);
    }
}
