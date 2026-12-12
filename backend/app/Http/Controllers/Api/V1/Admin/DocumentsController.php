<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Application\Ports\FileStorage;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Application\ReadModels\AdminReader;
use App\Application\Uploads\UploadedFile;
use App\Application\Uploads\UploadValidator;
use App\Http\Responses\ApiResponse;
use App\Http\Support\ActorResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * `GET /admin/documents/{id}`: un documento privado de un aliado (INE, comprobante, CV…). Responde el binario con su
 * `Content-Type` (por la firma real del archivo) y su nombre original en `Content-Disposition`, aunque el cliente pida JSON
 * (acuerdo 6); `404 not_found` si no existe. Cada apertura queda en el log.
 */
final class DocumentsController extends AdminController
{
    protected static function readActions(): array
    {
        return ['show'];
    }

    public function show(Request $request, AdminReader $admin, FileStorage $storage, LoggerInterface $logger, string $id): Response
    {
        $document = $admin->findDocument($id);
        $data = $document === null ? null : $storage->read(new StoredFile(StorageBucket::AllyDocuments, $document->path));
        if ($document === null || $data === null) {
            return ApiResponse::error('not_found', 'El documento no existe', [], Response::HTTP_NOT_FOUND);
        }

        $logger->info('Documento de aliado abierto', [
            'documentId' => $document->id,
            'allyId' => $document->allyId,
            'adminId' => ActorResolver::from($request)->userId,
        ]);
        $fileName = self::safeFileName($document->fileName ?? basename($document->path));

        return new HttpResponse($data, Response::HTTP_OK, [
            'Content-Type' => self::contentType($document->path, $data),
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_INLINE, $fileName, self::asciiFallback($fileName)),
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Tipo real por la firma de los bytes (como al subirlo) o, si no se reconoce, por la extensión de la ruta. */
    private static function contentType(string $path, string $data): string
    {
        $detected = UploadValidator::validate(new UploadedFile(basename($path), '', $data));
        if ($detected->isOk()) {
            return $detected->value()->contentType;
        }

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            default => 'application/octet-stream',
        };
    }

    /** Nombre sin separadores de ruta ni caracteres de control (no se aceptan en `Content-Disposition`). */
    private static function safeFileName(string $name): string
    {
        $clean = trim((string) preg_replace('/[\/\\\\\x00-\x1F\x7F]+/u', '_', $name));

        return $clean === '' ? 'documento' : $clean;
    }

    /** Versión ASCII del nombre para clientes que no entienden `filename*` (sin `%`, comillas ni caracteres no ASCII). */
    private static function asciiFallback(string $name): string
    {
        return (string) preg_replace('/[^\x20-\x7E]|[%"\\\\]/', '_', $name);
    }
}
