<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\PageRepository;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\TranslationService;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\ContentText;
use App\Domain\Cms\ContentValidator;
use App\Domain\Cms\Page;
use App\Domain\Cms\PageContent;
use App\Domain\Cms\PagePath;
use App\Domain\Cms\PageVersion;
use App\Domain\Cms\StringSite;
use App\Domain\Cms\VersionKind;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Crea la traducción de una página como borrador en el mismo grupo de traducción, con el texto traducido por el servicio de
 * traducción existente (Claude). Es de mejor esfuerzo: si la traducción falla, la copia queda en el idioma original. Siempre
 * requiere revisión antes de publicar (lo dice la nota de la versión). Solo se traduce la prosa (no ids, URLs ni variantes).
 */
final class TranslatePage
{
    /** Textos por llamada al servicio de traducción. */
    private const BATCH = 40;

    private const TITLE_KEY = '__title';

    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly TranslationService $translator,
        private readonly ContentValidator $validator,
        private readonly ContentSanitizer $sanitizer,
        private readonly PageSideEffects $effects,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
        private readonly CmsSettings $settings,
        private readonly LoggerInterface $logger,
    ) {}

    /** @return Result<string> id de la página traducida */
    public function execute(TranslatePageInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        $source = $this->pages->find($input->pageId);
        if ($source === null || $source->isArchived()) {
            return CmsError::notFound('La página no existe');
        }
        $target = $input->targetLocale;
        if ($source->locale === $target) {
            return CmsError::invalid('targetLocale', 'La página ya está en ese idioma', 'same_locale');
        }
        $existing = $this->translationIn($source, $target);
        if ($existing !== null) {
            return CmsError::invalid('targetLocale', 'Esa página ya tiene traducción en ese idioma', 'translation_exists', ['pageId' => $existing->id]);
        }

        $latest = $this->pages->latestVersion($source->id);
        $content = $latest !== null ? $latest->content : PageContent::blank($source->title, $this->settings->puckVersion);
        [$translated, $title, $complete] = $this->translate($content, $source->title, $source->locale, $target);

        return $this->transaction->run(function () use ($input, $source, $target, $translated, $title, $complete): Result {
            if ($this->translationIn($source, $target) !== null) {
                return CmsError::invalid('targetLocale', 'Esa página ya tiene traducción en ese idioma', 'translation_exists');
            }
            $path = $this->freePath($source->path, $target);
            if ($path === null) {
                return CmsError::invalid('path', 'Ya hay una página con esa ruta en el otro idioma', 'path_taken');
            }

            $now = $this->clock->now();
            $actorId = $input->actor->userId;
            $page = Page::create($this->ids->uuid(), $source->translationGroupId, $target, $path, $source->template, $title, null, $actorId, $now);
            $this->pages->insert($page);
            $note = $complete
                ? "Traducción automática desde {$source->locale->value}: requiere revisión"
                : 'Copia sin traducir (la traducción automática no respondió): requiere revisión';
            $version = PageVersion::create($this->ids->uuid(), $page->id, 1, VersionKind::Draft, $translated, $note, $actorId, $now);
            $this->pages->insertVersion($version);
            $page = $page->withDraftVersion($version->id, $actorId, $now);
            $this->pages->update($page);
            $this->effects->usagesChanged($page);
            $this->audit->record(new AuditEntry($actorId, 'cms.page.translated', 'page', $page->id, [
                'sourcePageId' => $source->id,
                'locale' => $target->value,
                'complete' => $complete,
            ]));

            return Result::ok($page->id);
        });
    }

    private function translationIn(Page $source, Locale $locale): ?Page
    {
        foreach ($this->pages->inGroup($source->translationGroupId) as $page) {
            if ($page->locale === $locale) {
                return $page;
            }
        }

        return null;
    }

    /** La misma ruta en el otro idioma o, si está ocupada, `-2`…`-9`. */
    private function freePath(PagePath $path, Locale $locale): ?PagePath
    {
        if ($this->pages->findByPath($locale, $path) === null) {
            return $path;
        }
        if ($path->isRoot()) {
            return null;
        }
        for ($n = 2; $n < 10; $n++) {
            $candidate = PagePath::parse("{$path->value}-{$n}", $this->settings->reservedSegments, $this->settings->editablePaths);
            if ($candidate->isOk() && $this->pages->findByPath($locale, $candidate->value()) === null) {
                return $candidate->value();
            }
        }

        return null;
    }

    /** @return array{PageContent, string, bool} contenido, título y si la traducción fue completa */
    private function translate(PageContent $content, string $title, Locale $from, Locale $to): array
    {
        $fields = [self::TITLE_KEY => $title];
        foreach ($content->strings() as ['site' => $site, 'value' => $value]) {
            if (ContentText::isProse($site->key, $value)) {
                $fields[$site->path] = $value;
            }
        }

        $translated = [];
        foreach (array_chunk($fields, self::BATCH, true) as $chunk) {
            try {
                $translated += $this->translator->translate($chunk, $from, $to);
            } catch (Throwable $error) {
                $this->logger->warning('No se pudo traducir la página', ['error' => $error->getMessage()]);
            }
        }
        $complete = count(array_intersect_key($translated, $fields)) === count($fields);

        $result = $this->sanitizer->page($content->mapStrings(
            static fn (string $value, StringSite $site): string => array_key_exists($site->path, $fields) && isset($translated[$site->path])
                ? $translated[$site->path]
                : $value,
        ));
        if ($this->validator->validatePage(json_decode($result->toJson(), true))->isErr()) {
            // La traducción dejó algún texto fuera de los límites: mejor la copia original que una página que no se puede guardar.
            return [$content, $title, false];
        }
        $newTitle = mb_substr(trim($translated[self::TITLE_KEY] ?? $title), 0, PageFields::MAX_TITLE);

        return [$result, $newTitle === '' ? $title : $newTitle, $complete];
    }
}
