<?php

declare(strict_types=1);

namespace App\Infrastructure\Cms;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\RevalidationNotifier;
use Illuminate\Contracts\Bus\Dispatcher;
use Psr\Log\LoggerInterface;

/**
 * Encola el aviso de revalidación (`RevalidateFrontendJob`). Sin `REVALIDATE_SECRET` no avisa (lo deja en el log): el front
 * rechazaría un aviso sin firma, y las páginas igual se actualizan al vencer su caché.
 */
final class QueuedRevalidationNotifier implements RevalidationNotifier
{
    public function __construct(
        private readonly Dispatcher $bus,
        private readonly Clock $clock,
        private readonly LoggerInterface $logger,
        private readonly string $frontendUrl,
        private readonly ?string $secret,
    ) {}

    public function revalidate(array $tags, array $paths = []): void
    {
        if ($this->secret === null || $this->secret === '') {
            $this->logger->info('Revalidación omitida: falta REVALIDATE_SECRET', ['tags' => $tags]);

            return;
        }
        $this->bus->dispatch(new RevalidateFrontendJob(
            endpoint: rtrim($this->frontendUrl, '/').'/api/revalidate',
            secret: $this->secret,
            tags: $tags,
            paths: $paths,
            queuedAt: $this->clock->now()->getTimestamp(),
        ));
    }
}
