<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Application\UseCases\Seo\RecordNotFound;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\NotFoundReportRequest;
use Symfony\Component\HttpFoundation\Response;

/** `POST /cms/not-found` (clave de servicio `X-Internal-Key`): registra un 404 del front y responde `204` sin cuerpo. */
final class NotFoundReportController extends Controller
{
    public function __invoke(NotFoundReportRequest $request, RecordNotFound $record): Response
    {
        $record->execute($request->toInput());

        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
