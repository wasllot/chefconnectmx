<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Shared\ErrorCode;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * Base de los controladores del panel de administración. Las LECTURAS (las acciones de `readActions()`) exigen aquí el rol de
 * administrador, antes de validar la petición: a cualquier otra persona, `403 forbidden`. Las ESCRITURAS las autoriza el caso de
 * uso (que responde `forbidden` con su propio mensaje).
 */
abstract class AdminController extends Controller implements HasMiddleware
{
    /**
     * Acciones de este controlador que son lecturas del panel.
     *
     * @return list<string>
     */
    abstract protected static function readActions(): array;

    /** @return list<Middleware> */
    public static function middleware(): array
    {
        return [new Middleware(self::requireAdminRole(...), only: static::readActions())];
    }

    /** @param  Closure(Request): mixed  $next */
    private static function requireAdminRole(Request $request, Closure $next): mixed
    {
        return ActorResolver::from($request)->isAdmin()
            ? $next($request)
            : ApiResponse::failure(ErrorCode::Forbidden, 'Solo el administrador puede ver esto');
    }
}
