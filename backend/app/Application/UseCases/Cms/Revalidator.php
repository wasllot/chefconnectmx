<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\PageRepository;
use App\Application\Ports\Cms\RevalidationNotifier;
use App\Application\UseCases\Support\BestEffort;
use App\Domain\Cms\Page;
use App\Domain\Cms\PagePath;
use Psr\Log\LoggerInterface;

/**
 * Pide al front invalidar su caché después de un cambio publicado. De mejor esfuerzo: si el aviso falla queda en el log y la
 * operación sigue siendo un éxito. Se llama siempre fuera de la transacción.
 */
final class Revalidator
{
    public function __construct(
        private readonly RevalidationNotifier $notifier,
        private readonly PageRepository $pages,
        private readonly LoggerInterface $logger,
    ) {}

    /**
     * @param  list<string>  $tags
     * @param  list<string>  $paths
     */
    public function tags(array $tags, array $paths = []): void
    {
        $tags = array_values(array_unique($tags));
        if ($tags === []) {
            return;
        }
        $paths = array_values(array_unique($paths));
        BestEffort::run($this->logger, 'revalidación del front', fn () => $this->notifier->revalidate($tags, $paths));
    }

    /**
     * Una página cambió de lo que ve el público: su ruta (y la anterior, si cambió), sus traducciones (su hreflang apunta a ella),
     * el sitemap y el índice general de páginas.
     */
    public function page(Page $page, ?PagePath $previousPath = null): void
    {
        $tags = [CacheTags::page($page->locale, $page->path->value), CacheTags::SITEMAP];
        $paths = [$page->path->localized($page->locale)];
        if ($previousPath !== null && ! $previousPath->equals($page->path)) {
            $tags[] = CacheTags::page($page->locale, $previousPath->value);
            $paths[] = $previousPath->localized($page->locale);
        }
        foreach ($this->pages->inGroup($page->translationGroupId) as $sibling) {
            if ($sibling->id !== $page->id && $sibling->isPublished()) {
                $tags[] = CacheTags::page($sibling->locale, $sibling->path->value);
                $paths[] = $sibling->path->localized($sibling->locale);
            }
        }
        $this->tags($tags, $paths);
    }
}
