<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * IP real del visitante cuando la petición la reenvía el servidor del front.
 *
 * Todas las llamadas a la API salen del servidor de Next, así que sin esto `$request->ip()` sería la de ese servidor para
 * todos los visitantes y compartirían los límites de uso (300 por minuto en general y 20 intentos de inicio de sesión por
 * minuto, ver `FoundationServiceProvider`). El front manda `X-Client-Ip` junto con `X-Internal-Key`; solo con la clave
 * válida (comparación en tiempo constante) se toma como la IP de la petición. Sin clave o con una IP inválida, la cabecera
 * se ignora y manda la IP de la conexión, como siempre: nadie de fuera puede elegir su IP.
 */
final class UseForwardedClientIp
{
    public function handle(Request $request, Closure $next): Response
    {
        $ip = $request->header('X-Client-Ip');
        if (is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false && self::fromTrustedFront($request)) {
            $request->server->set('REMOTE_ADDR', $ip);
            // Las cabeceras de proxy describen el salto front → API; con la IP ya resuelta, ya no aplican.
            foreach (['X-Forwarded-For', 'Forwarded'] as $header) {
                $request->headers->remove($header);
            }
            $request->server->remove('HTTP_X_FORWARDED_FOR');
            $request->server->remove('HTTP_FORWARDED');
        }

        $response = $next($request);

        return $response instanceof Response ? $response : response()->json($response);
    }

    private static function fromTrustedFront(Request $request): bool
    {
        $expected = config('chefconnect.cms.internal_api_key');
        $given = $request->header('X-Internal-Key');

        return is_string($expected) && $expected !== '' && is_string($given) && hash_equals($expected, $given);
    }
}
