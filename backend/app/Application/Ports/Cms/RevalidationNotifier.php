<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use Throwable;

/**
 * Aviso al front de que algo publicado cambió (`POST {FRONTEND_URL}/api/revalidate`, firmado con HMAC): Next invalida su caché
 * por etiquetas (`cms:path:es:/nosotros`, `cms:sitemap`…). Es de mejor esfuerzo y va encolado: un aviso caído nunca revierte
 * una publicación (la página se actualiza igual al vencer su caché).
 */
interface RevalidationNotifier
{
    /**
     * @param  list<string>  $tags
     * @param  list<string>  $paths  Rutas públicas con prefijo de idioma (`/es/nosotros`).
     *
     * @throws Throwable si no se pudo encolar
     */
    public function revalidate(array $tags, array $paths = []): void;
}
