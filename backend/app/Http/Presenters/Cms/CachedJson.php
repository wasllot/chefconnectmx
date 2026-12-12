<?php

declare(strict_types=1);

namespace App\Http\Presenters\Cms;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Respuesta pública cacheable: `{ "data": … }` con `ETag` (SHA-1 del cuerpo) y `Cache-Control: public, max-age, stale-while-
 * revalidate`. Si la petición trae `If-None-Match` con ese ETag, responde `304` sin cuerpo (mismas cabeceras).
 */
final class CachedJson
{
    public static function respond(Request $request, mixed $data, int $maxAge = 60, int $staleWhileRevalidate = 600): Response
    {
        $body = (string) json_encode(['data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return self::fromBody($request, $body, "public, max-age={$maxAge}, stale-while-revalidate={$staleWhileRevalidate}");
    }

    /** Sin caché compartida (vista previa de borradores). */
    public static function private(mixed $data): Response
    {
        return new Response((string) json_encode(['data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Con un ETag ya calculado (p. ej. la versión de la instantánea de redirecciones). */
    public static function withEtag(Request $request, mixed $data, string $etag, string $cacheControl): Response
    {
        $etag = '"'.trim($etag, '"').'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => $cacheControl];
        if (self::matches($request, $etag)) {
            return new Response('', 304, $headers);
        }

        return new Response((string) json_encode(['data' => $data], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 200, $headers + ['Content-Type' => 'application/json']);
    }

    private static function fromBody(Request $request, string $body, string $cacheControl): Response
    {
        $etag = '"'.sha1($body).'"';
        $headers = ['ETag' => $etag, 'Cache-Control' => $cacheControl];
        if (self::matches($request, $etag)) {
            return new Response('', 304, $headers);
        }

        return new Response($body, 200, $headers + ['Content-Type' => 'application/json']);
    }

    private static function matches(Request $request, string $etag): bool
    {
        foreach ($request->getETags() as $candidate) {
            if ($candidate === '*' || str_replace('W/', '', $candidate) === $etag) {
                return true;
            }
        }

        return false;
    }
}
