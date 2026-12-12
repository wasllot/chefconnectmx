<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\PageRepository;
use App\Application\Ports\Cms\PreviewGrant;
use App\Application\Ports\Cms\PreviewTokens;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;

/** Emite un token firmado de vida corta (≤ 30 minutos) para ver el borrador de una página en el front. */
final class IssuePreviewToken
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly PreviewTokens $tokens,
        private readonly Clock $clock,
        private readonly CmsSettings $settings,
    ) {}

    /** @return Result<PreviewLink> */
    public function execute(IssuePreviewTokenInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $page = $this->pages->find($input->pageId);
        if ($page === null || $page->isArchived()) {
            return CmsError::notFound('La página no existe');
        }
        if ($input->versionNo !== null && $this->pages->version($page->id, $input->versionNo) === null) {
            return CmsError::notFound('Esa versión no existe');
        }

        $maxMinutes = max(1, min(30, $this->settings->previewTtlMinutes));
        $minutes = max(1, min($maxMinutes, $input->ttlMinutes ?? $maxMinutes));
        $expiresAt = $this->clock->now()->modify("+{$minutes} minutes");
        $token = $this->tokens->issue(new PreviewGrant($page->id, $input->versionNo, $expiresAt));

        return Result::ok(new PreviewLink(
            url: rtrim($this->settings->frontendUrl, '/').'/api/draft?token='.rawurlencode($token),
            token: $token,
            path: $page->path->localized($page->locale),
            expiresAt: $expiresAt,
        ));
    }
}
