<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\PageRepository;
use App\Domain\Cms\Page;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Tarea `cms:publish-scheduled` (cada minuto): publica lo programado cuya hora llegó y despublica lo que venció; luego avisa al
 * front. Idempotente (cada página se revisa con su candado) y un fallo en una página no detiene las demás.
 */
final class PublishScheduledPages
{
    public function __construct(
        private readonly PageRepository $pages,
        private readonly CmsTransaction $transaction,
        private readonly PagePublisher $publisher,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
        private readonly LoggerInterface $logger,
    ) {}

    /** @return array{published: int, unpublished: int} */
    public function execute(): array
    {
        $now = $this->clock->now();
        $changed = [];
        $published = 0;
        $unpublished = 0;

        foreach ($this->pages->dueForPublish($now) as $id) {
            $page = $this->safely($id, fn (): ?Page => $this->transaction->run(function () use ($id, $now): ?Page {
                $page = $this->pages->lock($id);
                if ($page === null || $page->isArchived() || $page->scheduledVersionId === null || $page->publishAt === null || $page->publishAt > $now) {
                    return null;
                }
                $version = $this->pages->versionById($page->scheduledVersionId);

                return $version === null ? null : $this->publisher->publishNow($page, $version, $page->unpublishAt, null, true);
            }));
            if ($page !== null) {
                $published++;
                $changed[] = $page;
            }
        }

        foreach ($this->pages->dueForUnpublish($now) as $id) {
            $page = $this->safely($id, fn (): ?Page => $this->transaction->run(function () use ($id, $now): ?Page {
                $page = $this->pages->lock($id);
                if ($page === null || ! $page->isPublished() || $page->unpublishAt === null || $page->unpublishAt > $now) {
                    return null;
                }
                $this->publisher->unpublishNow($page, null, true);

                return $page;
            }));
            if ($page !== null) {
                $unpublished++;
                $changed[] = $page;
            }
        }

        foreach ($changed as $page) {
            $this->revalidator->page($page);
        }

        return ['published' => $published, 'unpublished' => $unpublished];
    }

    /** @param  callable(): ?Page  $work */
    private function safely(string $pageId, callable $work): ?Page
    {
        try {
            return $work();
        } catch (Throwable $error) {
            $this->logger->error('No se pudo aplicar la programación de una página', ['pageId' => $pageId, 'error' => $error->getMessage()]);

            return null;
        }
    }
}
