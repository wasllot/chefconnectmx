<?php

declare(strict_types=1);

namespace App\Domain\Cms;

/**
 * Primeros segmentos de ruta que una página del builder no puede usar (docs/research/03 §6.2): las carpetas de
 * `src/app/[locale]/*` del front, los tipos de aliado en ambos idiomas, las rutas técnicas y los idiomas.
 *
 * La misma lista está en `shared/cms-blocks.json` (`reservedSegments`), que lee el front para su prueba de contrato contra sus
 * carpetas; una prueba de PHP exige que ambas coincidan.
 */
final class ReservedSegments
{
    public const ALL = [
        '_next',
        'admin',
        'allies',
        'ally',
        'api',
        'auth',
        'become-an-ally',
        'bookings',
        'chef',
        'dev',
        'en',
        'es',
        'faq',
        'forgot-password',
        'guarantee',
        'how-it-works',
        'legal',
        'login',
        'mixologist',
        'mixologo',
        'occasions',
        'register',
        'reset-password',
        'sommelier',
        'verification',
        'zones',
    ];

    /**
     * Rutas exactas de páginas en código que el CMS sí puede ocupar aunque su primer segmento esté reservado: la página del
     * CMS publicada en esa ruta reemplaza a la de código, que sigue siendo el respaldo mientras no haya una publicada. Solo la
     * ruta exacta (`/faq`); los niveles de abajo (`/faq/otra`) siguen reservados. Misma lista que `editablePaths` de
     * `shared/cms-blocks.json`.
     */
    public const EDITABLE_PATHS = [
        '/become-an-ally',
        '/faq',
        '/guarantee',
        '/how-it-works',
        '/legal/privacy',
        '/legal/terms',
        '/verification',
    ];

    public static function isReserved(string $segment): bool
    {
        return in_array(mb_strtolower($segment), self::ALL, true);
    }
}
