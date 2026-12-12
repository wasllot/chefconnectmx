<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Application\UseCases\Cms\PublishScheduledPages;
use Illuminate\Console\Command;

/**
 * `php artisan cms:publish-scheduled` — publica las páginas programadas cuya hora llegó y despublica las vencidas; avisa al
 * front. La registra `CmsServiceProvider` en el planificador (cada minuto); es idempotente.
 */
final class PublishScheduledPagesCommand extends Command
{
    protected $signature = 'cms:publish-scheduled';

    protected $description = 'Publica y despublica las páginas del builder programadas';

    public function handle(PublishScheduledPages $publishScheduledPages): int
    {
        $result = $publishScheduledPages->execute();
        $this->components->info("Páginas publicadas: {$result['published']} · despublicadas: {$result['unpublished']}");

        return self::SUCCESS;
    }
}
