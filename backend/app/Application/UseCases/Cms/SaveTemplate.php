<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTemplateRepository;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\IdGenerator;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\CmsTemplate;
use App\Domain\Cms\ContentValidator;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Crea o actualiza una plantilla de página (el sobre se valida y sanea como el de una página). */
final class SaveTemplate
{
    public function __construct(
        private readonly CmsTemplateRepository $templates,
        private readonly MediaRepository $media,
        private readonly CmsTransaction $transaction,
        private readonly ContentValidator $validator,
        private readonly ContentSanitizer $sanitizer,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {}

    /** @return Result<CmsTemplate> */
    public function execute(SaveTemplateInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $name = Text::trim($input->name);
        if ($name === '' || mb_strlen($name) > 120) {
            return CmsError::invalid('name', 'El nombre es obligatorio (hasta 120 caracteres)', 'invalid_name');
        }
        $description = Text::trim($input->description);
        if (mb_strlen($description) > 500) {
            return CmsError::invalid('description', 'La descripción no puede pasar de 500 caracteres', 'invalid_description');
        }
        $validated = $this->validator->validatePage($input->content);
        if ($validated->isErr()) {
            return $validated;
        }
        $content = $this->sanitizer->page($validated->value());
        if ($input->thumbnailMediaId !== null && $this->media->find($input->thumbnailMediaId) === null) {
            return CmsError::invalid('thumbnailMediaId', 'La miniatura no existe', 'unknown_media');
        }

        return $this->transaction->run(function () use ($input, $name, $description, $content): Result {
            $now = $this->clock->now();
            if ($input->id === null) {
                $template = new CmsTemplate($this->ids->uuid(), $name, $description, $input->locale, $content, $input->thumbnailMediaId, false, $input->actor->userId, $now, $now);
                $this->templates->insert($template);
            } else {
                $existing = $this->templates->find($input->id);
                if ($existing === null) {
                    return CmsError::notFound('La plantilla no existe');
                }
                $template = $existing->withChanges($name, $description, $input->locale, $content, $input->thumbnailMediaId, $now);
                $this->templates->update($template);
            }
            $this->media->replaceUsages('template', $template->id, array_values(array_unique(array_filter([
                ...$template->content->mediaIds(),
                $template->thumbnailMediaId,
            ], 'is_string'))));

            return Result::ok($template);
        });
    }
}
