<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Rules\BusinessRules;
use App\Http\Controllers\Controller;
use App\Http\Presenters\CatalogPresenter;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Storage;

/**
 * `GET /meta`: lo que el front necesita de la configuración del back-end: reglas de negocio vigentes, versiones de los textos
 * legales, contacto y la base pública de las fotos (`{mediaBaseUrl}/{ruta}`).
 */
final class MetaController extends Controller
{
    public function __invoke(BusinessRules $rules): JsonResponse
    {
        $whatsapp = config('chefconnect.whatsapp_number');

        return ApiResponse::data([
            'rules' => CatalogPresenter::businessRules($rules),
            'termsVersion' => (string) config('chefconnect.terms_version'),
            'privacyVersion' => (string) config('chefconnect.privacy_version'),
            'supportEmail' => (string) config('chefconnect.support_email'),
            'whatsappNumber' => is_string($whatsapp) && $whatsapp !== '' ? $whatsapp : null,
            'mediaBaseUrl' => rtrim(Storage::disk((string) config('chefconnect.storage.public_disk', 'ally-media'))->url(''), '/'),
        ]);
    }
}
