<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Seo\Redirects\RedirectTrace;
use DateTimeImmutable;

/**
 * Resumen SEO del sitio (`GET /admin/seo/audit`) sobre las páginas publicadas: sin título o descripción propios, títulos y
 * descripciones repetidos (ya resueltos con plantillas), `noindex`, sin traducción publicada, huérfanas (sin enlaces internos
 * entrantes de páginas ni globales), puntaje SEO bajo y redirecciones en cadena o en bucle.
 */
final readonly class SeoAuditReport
{
    /**
     * @param  list<SeoAuditItem>  $missingTitle
     * @param  list<SeoAuditItem>  $missingDescription
     * @param  list<array{value: string, items: list<SeoAuditItem>}>  $duplicateTitles
     * @param  list<array{value: string, items: list<SeoAuditItem>}>  $duplicateDescriptions
     * @param  list<SeoAuditItem>  $noindex
     * @param  list<SeoAuditItem>  $missingTranslation
     * @param  list<SeoAuditItem>  $orphans
     * @param  list<SeoAuditItem>  $lowScores
     * @param  list<array{from: string, trace: RedirectTrace}>  $redirectChains
     */
    public function __construct(
        public DateTimeImmutable $generatedAt,
        public int $publishedPages,
        public int $activeRedirects,
        public array $missingTitle,
        public array $missingDescription,
        public array $duplicateTitles,
        public array $duplicateDescriptions,
        public array $noindex,
        public array $missingTranslation,
        public array $orphans,
        public array $lowScores,
        public array $redirectChains,
    ) {}
}
