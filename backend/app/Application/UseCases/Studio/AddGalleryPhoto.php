<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\FileStorage;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\Repositories;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Application\Ports\UnitOfWork;
use App\Application\Uploads\UploadValidator;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Agrega una foto a la galería pública del aliado (máximo 12). El archivo se verifica por su firma real, no por la extensión
 * ni por el tipo que declara el navegador.
 */
final readonly class AddGalleryPhoto
{
    private const MAX_GALLERY_PHOTOS = 12;

    public function __construct(
        private UnitOfWork $uow,
        private IdGenerator $ids,
        private FileStorage $storage,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<SavedPhoto> */
    public function execute(AddGalleryPhotoInput $input): Result
    {
        $check = UploadValidator::validate($input->file, [UploadValidator::IMAGE]);
        if ($check->isErr()) {
            return $check;
        }
        $upload = $check->value();

        $own = $this->uow->run(static fn (Repositories $repositories): Result => StudioAccess::own($repositories, $input->actor));
        if ($own->isErr()) {
            return $own;
        }
        if (count($own->value()->galleryPaths) >= self::MAX_GALLERY_PHOTOS) {
            return Result::fail(ErrorCode::ValidationFailed, 'La galería admite hasta '.self::MAX_GALLERY_PHOTOS.' fotos');
        }

        // Fuera de la transacción: subir un archivo no se puede revertir ni repetir ante un reintento por deadlock.
        $path = "{$input->actor->userId}/gallery-{$this->ids->uuid()}.{$upload->extension}";
        try {
            $this->storage->upload(new StoredFile(StorageBucket::AllyMedia, $path), $input->file->data, $upload->contentType);
        } catch (Throwable $error) {
            $this->logger->error('No se pudo subir una foto', ['error' => $error->getMessage()]);

            return Result::fail(ErrorCode::UploadFailed, 'No se pudo guardar la foto');
        }

        return $this->uow->run(static function (Repositories $repositories) use ($input, $path): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            $repositories->studio->setMedia($own->value()->allyId, galleryPaths: [...$own->value()->galleryPaths, $path]);

            return Result::ok(new SavedPhoto($path));
        });
    }
}
