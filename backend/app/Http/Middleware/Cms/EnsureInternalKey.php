<?php

declare(strict_types=1);

namespace App\Http\Middleware\Cms;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas de servicio (servidor del front → API): exige la cabecera `X-Internal-Key` igual a `INTERNAL_API_KEY` (comparación en
 * tiempo constante). Sin clave configurada falla cerrado: `401 unauthenticated` siempre.
 */
final class EnsureInternalKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = config('chefconnect.cms.internal_api_key');
        $given = $request->header('X-Internal-Key');
        if (! is_string($expected) || $expected === '' || ! is_string($given) || ! hash_equals($expected, $given)) {
            return ApiResponse::error('unauthenticated', 'Clave de servicio inválida', [], Response::HTTP_UNAUTHORIZED);
        }

        $response = $next($request);

        return $response instanceof Response ? $response : response()->json($response);
    }
}
