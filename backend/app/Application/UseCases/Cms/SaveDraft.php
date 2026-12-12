<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\PageRepository;
use App\Application\Ports\IdGenerator;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\ContentValidator;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\VersionKind;
use App\Domain\Cms\VersionPolicy;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Guarda el contenido como una versión nueva (autoguardado o borrador) con control de concurrencia optimista:
 *
 *  1. Valida el sobre (tamaño, profundidad, bloques, tipos, URLs, longitudes) y sanea el HTML de los textos enriquecidos.
 *  2. Si otra persona guardó después de `baseVersionNo` → `409 concurrency_conflict` (con `currentVersionNo`).
 *  3. Si el contenido es idéntico a la última versión no crea otra (un guardado manual "promueve" el autoguardado a borrador).
 *  4. Conserva los últimos 50 autoguardados; recalcula los usos de medios y bloques.
 */
final class SaveDraft
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly ContentValidator $validator,
        private readonly ContentSanitizer $sanitizer,
        private readonly PageSideEffects $effects,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
    ) {}

    /** @return Result<array{versionNo: int, contentSha1: string, created: bool}> */
    public function execute(SaveDraftInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $validated = $this->validator->validatePage($input->content);
        if ($validated->isErr()) {
            return $validated;
        }
        $content = $this->sanitizer->page($validated->value());
        $note = $input->note === null || Text::trim($input->note) === '' ? null : mb_substr(Text::trim($input->note), 0, 200);

        return $this->transaction->run(function () use ($input, $content, $note): Result {
            $page = $this->pages->lock($input->pageId);
            if ($page === null || $page->isArchived()) {
                return CmsError::notFound('La página no existe');
            }
            $latest = $this->pages->latestVersion($page->id);
            $latestNo = $latest === null ? 0 : $latest->versionNo;
            $base = VersionPolicy::checkBase($input->baseVersionNo, $latestNo);
            if ($base->isErr()) {
                return $base;
            }

            $sha1 = $content->sha1();
            if ($latest !== null && $latest->contentSha1 === $sha1) {
                if (! $input->autosave && $latest->kind === VersionKind::Autosave) {
                    $this->pages->setVersionKind($latest->id, VersionKind::Draft);
                }

                return Result::ok(['versionNo' => $latestNo, 'contentSha1' => $sha1, 'created' => false]);
            }

            $now = $this->clock->now();
            $kind = $input->autosave ? VersionKind::Autosave : VersionKind::Draft;
            $version = PageVersion::create($this->ids->uuid(), $page->id, $latestNo + 1, $kind, $content, $note, $input->actor->userId, $now);
            $this->pages->insertVersion($version);
            $page = $page->withDraftVersion($version->id, $input->actor->userId, $now);
            $this->pages->update($page);
            if ($input->autosave) {
                // La versión nueva es la más reciente: siempre queda entre las 50. Lo publicado o programado nunca se borra.
                $protected = array_values(array_filter([$page->publishedVersionId, $page->scheduledVersionId]));
                $this->pages->pruneAutosaves($page->id, VersionPolicy::AUTOSAVE_KEEP, $protected);
            }
            $this->effects->usagesChanged($page);

            return Result::ok(['versionNo' => $version->versionNo, 'contentSha1' => $sha1, 'created' => true]);
        });
    }
}
