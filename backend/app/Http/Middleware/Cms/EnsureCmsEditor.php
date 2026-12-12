<?php

declare(strict_types=1);

namespace App\Http\Middleware\Cms;

use App\Application\UseCases\Cms\CmsAccess;
use App\Domain\Shared\ErrorCode;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rutas de administración del contenido: solo el rol `editor` o el administrador (`403 forbidden` a cualquier otra sesión).
 * Con el parámetro `admin` (`EnsureCmsEditor::class.':admin'`), solo el administrador. Los casos de uso vuelven a autorizar.
 */
final class EnsureCmsEditor
{
    public function handle(Request $request, Closure $next, ?string $level = null): Response
    {
        $actor = ActorResolver::from($request);
        $allowed = $level === 'admin' ? $actor->isAdmin() : CmsAccess::canEdit($actor);
        if (! $allowed) {
            return ApiResponse::failure(
                ErrorCode::Forbidden,
                $level === 'admin' ? 'Solo el administrador puede ver o cambiar esto' : 'Solo el equipo de contenido puede entrar aquí',
            );
        }

        $response = $next($request);

        return $response instanceof Response ? $response : response()->json($response);
    }
}
