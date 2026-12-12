<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\Cms\SeoSettingsRepository;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Cms\CmsError;
use App\Domain\Seo\SeoSettings;
use App\Domain\Shared\Result;

/** Cambia ajustes SEO del sitio (solo administrador). Las imágenes (OG por defecto, logotipo) deben ser imágenes de la biblioteca. */
final class SaveSeoSettings
{
    public function __construct(
        private readonly SeoSettingsRepository $settings,
        private readonly MediaRepository $media,
        private readonly CmsTransaction $transaction,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {}

    /** @return Result<SeoSettings> */
    public function execute(SaveSeoSettingsInput $input): Result
    {
        $allowed = CmsAccess::requireAdmin($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $updated = $this->settings->load()->apply($input->changes);
        if ($updated->isErr()) {
            return $updated;
        }
        $settings = $updated->value();
        $images = array_values(array_filter([$settings->defaultOgImageMediaId, $settings->organization['logoMediaId']], 'is_string'));
        foreach ($images as $id) {
            $asset = $this->media->find($id);
            if ($asset === null || ! $asset->isImage()) {
                return CmsError::invalid('defaultOgImageMediaId', 'Las imágenes deben ser imágenes de la biblioteca de medios', 'unknown_media');
            }
        }

        $this->transaction->run(function () use ($settings, $images, $input): void {
            $this->settings->save($settings, $input->actor->userId, $this->clock->now());
            $this->media->replaceUsages('setting', 'seo', $images);
            $this->audit->record(new AuditEntry($input->actor->userId, 'seo.settings.updated', 'seo_settings', 'site', ['changed' => array_keys($input->changes)]));
        });
        $this->revalidator->tags([CacheTags::SEO_SETTINGS, CacheTags::SEO, CacheTags::CMS]);

        return Result::ok($settings);
    }
}
