<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsBlockRepository;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\IdGenerator;
use App\Domain\Cms\CmsBlock;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\ContentValidator;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Crea o actualiza un bloque reutilizable (componentes de Puck validados y saneados como el contenido de una página). */
final class SaveBlock
{
    public function __construct(
        private readonly CmsBlockRepository $blocks,
        private readonly MediaRepository $media,
        private readonly CmsTransaction $transaction,
        private readonly ContentValidator $validator,
        private readonly ContentSanitizer $sanitizer,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {}

    /** @return Result<CmsBlock> */
    public function execute(SaveBlockInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $name = Text::trim($input->name);
        if ($name === '' || mb_strlen($name) > 120) {
            return CmsError::invalid('name', 'El nombre es obligatorio (hasta 120 caracteres)', 'invalid_name');
        }
        $components = $this->validator->validateComponents($input->content);
        if ($components->isErr()) {
            return $components;
        }
        $content = $this->sanitizer->components($components->value());
        if ($input->thumbnailMediaId !== null && $this->media->find($input->thumbnailMediaId) === null) {
            return CmsError::invalid('thumbnailMediaId', 'La miniatura no existe', 'unknown_media');
        }

        return $this->transaction->run(function () use ($input, $name, $content): Result {
            $now = $this->clock->now();
            $actorId = $input->actor->userId;
            if ($input->id === null) {
                $block = new CmsBlock($this->ids->uuid(), $name, $input->kind, $content, $input->thumbnailMediaId, $actorId, $actorId, $now, $now);
                $this->blocks->insert($block);
            } else {
                $existing = $this->blocks->find($input->id);
                if ($existing === null) {
                    return CmsError::notFound('El bloque no existe');
                }
                $block = $existing->withChanges($name, $input->kind, $content, $input->thumbnailMediaId, $actorId, $now);
                $this->blocks->update($block);
            }
            $this->media->replaceUsages('block', $block->id, array_values(array_unique(array_filter([
                ...$block->asPageContent()->mediaIds(),
                $block->thumbnailMediaId,
            ], 'is_string'))));

            return Result::ok($block);
        });
    }
}
