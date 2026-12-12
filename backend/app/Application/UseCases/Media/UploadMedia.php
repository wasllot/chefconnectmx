<?php

declare(strict_types=1);

namespace App\Application\UseCases\Media;

use App\Application\Ports\Clock;
use App\Application\Ports\Cms\ImageProcessor;
use App\Application\Ports\Cms\MediaFolderRepository;
use App\Application\Ports\Cms\MediaRepository;
use App\Application\Ports\FileStorage;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Application\Uploads\UploadedFile;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\CmsSettings;
use App\Domain\Cms\CmsError;
use App\Domain\Cms\Media\MediaAsset;
use App\Domain\Cms\Media\MediaRules;
use App\Domain\Cms\Media\MediaType;
use App\Domain\Cms\Media\MediaVariant;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sube archivos a la biblioteca de medios (§6.8): tipo por la **firma real** (JPEG, PNG, WebP, AVIF o PDF; nunca SVG), hasta
 * `CMS_MAX_UPLOAD_MB` (10 MB), nombres regenerados (`cms/AAAA/MM/<uuid>.<ext>`) en el disco público `ally-media` y, para las
 * imágenes, derivados WebP 640/1024/1600/2400 (sin ampliar), ancho/alto y color dominante. Un archivo idéntico (mismo SHA-256)
 * no se vuelve a guardar: se devuelve el existente.
 *
 * Primero se validan todos los archivos; si uno no sirve no se guarda ninguno.
 */
final class UploadMedia
{
    public const MAX_FILES = 20;

    private const DISK = 'ally-media';

    public function __construct(
        private readonly MediaRepository $media,
        private readonly MediaFolderRepository $folders,
        private readonly FileStorage $storage,
        private readonly ImageProcessor $images,
        private readonly IdGenerator $ids,
        private readonly Clock $clock,
        private readonly CmsSettings $settings,
        private readonly LoggerInterface $logger,
    ) {}

    /** @return Result<list<MediaAsset>> */
    public function execute(UploadMediaInput $input): Result
    {
        $allowed = CmsAccess::requireEditor($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        if ($input->files === [] || count($input->files) > self::MAX_FILES) {
            return Result::fail(ErrorCode::UploadInvalid, 'Sube entre 1 y '.self::MAX_FILES.' archivos');
        }
        if ($input->folderId !== null && $this->folders->find($input->folderId) === null) {
            return CmsError::invalid('folderId', 'La carpeta no existe', 'unknown_folder');
        }

        $checked = [];
        foreach ($input->files as $index => $file) {
            $type = $this->check($file, $index);
            if ($type->isErr()) {
                return $type;
            }
            $checked[] = [$file, $type->value()];
        }

        $assets = [];
        foreach ($checked as [$file, $type]) {
            $asset = $this->store($file, $type, $input->folderId, $input->actor->userId);
            if ($asset->isErr()) {
                return $asset;
            }
            $assets[] = $asset->value();
        }

        return Result::ok($assets);
    }

    /** @return Result<MediaType> */
    private function check(UploadedFile $file, int $index): Result
    {
        $size = strlen($file->data);
        $details = ['file' => $index, 'name' => MediaRules::displayName($file->fileName)];
        if ($size === 0 || $size > $this->settings->maxUploadBytes) {
            return Result::fail(ErrorCode::UploadInvalid, 'Cada archivo debe pesar como máximo '.intdiv($this->settings->maxUploadBytes, 1024 * 1024).' MB', $details + ['bytes' => $size]);
        }
        if (MediaType::looksLikeSvg($file->data)) {
            return Result::fail(ErrorCode::UploadInvalid, 'No se admiten SVG; usa PNG, JPEG, WebP o AVIF', $details);
        }
        $type = MediaType::detect($file->data);
        if ($type === null) {
            return Result::fail(ErrorCode::UploadInvalid, 'Tipo de archivo no permitido (JPEG, PNG, WebP, AVIF o PDF)', $details);
        }
        if ($type->isImage()) {
            $info = $this->images->dimensions($file->data);
            if ($info === null) {
                return Result::fail(ErrorCode::UploadInvalid, 'La imagen está dañada o no se puede leer', $details);
            }
            if ($info->width * $info->height > MediaRules::MAX_PIXELS) {
                return Result::fail(ErrorCode::UploadInvalid, 'La imagen es demasiado grande (máximo 40 megapíxeles)', $details);
            }
        }

        return Result::ok($type);
    }

    /** @return Result<MediaAsset> */
    private function store(UploadedFile $file, MediaType $type, ?string $folderId, string $actorId): Result
    {
        $sha256 = hash('sha256', $file->data);
        $existing = $this->media->findBySha256($sha256);
        if ($existing !== null) {
            return Result::ok($existing);
        }

        $id = $this->ids->uuid();
        $now = $this->clock->now();
        $directory = 'cms/'.$now->format('Y/m');
        $path = "{$directory}/{$id}.{$type->extension()}";
        $width = null;
        $height = null;
        $dominant = null;
        $derived = [];
        if ($type->isImage()) {
            try {
                $processed = $this->images->process($file->data, MediaRules::variantWidths(...));
            } catch (Throwable $error) {
                $this->logger->warning('No se pudo procesar la imagen subida', ['error' => $error->getMessage()]);

                return Result::fail(ErrorCode::UploadInvalid, 'La imagen está dañada o no se puede procesar', ['name' => MediaRules::displayName($file->fileName)]);
            }
            $width = $processed->width;
            $height = $processed->height;
            $dominant = $processed->dominantColor;
            $derived = $processed->derived;
        }

        $written = [];
        $variants = [];
        try {
            $this->storage->upload(new StoredFile(StorageBucket::AllyMedia, $path), $file->data, $type->value);
            $written[] = $path;
            foreach ($derived as $image) {
                $variantPath = "{$directory}/{$id}-{$image->width}.{$image->format}";
                $this->storage->upload(new StoredFile(StorageBucket::AllyMedia, $variantPath), $image->bytes, 'image/'.$image->format);
                $written[] = $variantPath;
                $variants[] = new MediaVariant($image->width, $image->height, $image->format, $variantPath, strlen($image->bytes));
            }

            $asset = new MediaAsset(
                id: $id,
                folderId: $folderId,
                disk: self::DISK,
                path: $path,
                originalName: MediaRules::displayName($file->fileName),
                type: $type,
                sizeBytes: strlen($file->data),
                width: $width,
                height: $height,
                sha256: $sha256,
                alt: new LocalizedText('', ''),
                title: new LocalizedText('', ''),
                caption: new LocalizedText('', ''),
                focalX: 50,
                focalY: 50,
                variants: $variants,
                dominantColor: $dominant,
                uploadedBy: $actorId,
                createdAt: $now,
                updatedAt: $now,
                deletedAt: null,
            );
            $this->media->insert($asset);

            return Result::ok($asset);
        } catch (Throwable $error) {
            foreach ($written as $orphan) {
                try {
                    $this->storage->remove(new StoredFile(StorageBucket::AllyMedia, $orphan));
                } catch (Throwable) {
                    // Se reporta el error original; un archivo huérfano no rompe nada.
                }
            }
            $this->logger->error('No se pudo guardar un medio', ['error' => $error->getMessage()]);

            return Result::fail(ErrorCode::UploadFailed, 'No se pudo guardar el archivo; inténtalo de nuevo');
        }
    }
}
