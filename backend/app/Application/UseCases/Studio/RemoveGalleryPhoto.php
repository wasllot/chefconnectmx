<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\FileStorage;
use App\Application\Ports\Repositories;
use App\Application\Ports\StorageBucket;
use App\Application\Ports\StoredFile;
use App\Application\Ports\UnitOfWork;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;
use Throwable;

/** Quita una foto de la galería (y borra el archivo, de mejor esfuerzo); si el perfil queda incompleto, se despublica. */
final readonly class RemoveGalleryPhoto
{
    public function __construct(
        private UnitOfWork $uow,
        private BusinessRules $rules,
        private FileStorage $storage,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<StudioChange> */
    public function execute(RemoveGalleryPhotoInput $input): Result
    {
        $result = $this->uow->run(function (Repositories $repositories) use ($input): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            $view = $own->value();
            if (! in_array($input->path, $view->galleryPaths, true)) {
                return Result::fail(ErrorCode::NotFound, 'La foto no existe');
            }
            $repositories->studio->setMedia($view->allyId, galleryPaths: array_values(array_filter(
                $view->galleryPaths,
                static fn (string $path): bool => $path !== $input->path,
            )));

            return Result::ok(new StudioChange(StudioAccess::unpublishIfIncomplete($repositories, $input->actor, $this->rules)));
        });

        if ($result->isOk()) {
            // El cambio ya quedó guardado: un archivo que no se pudo borrar solo ocupa espacio.
            try {
                $this->storage->remove(new StoredFile(StorageBucket::AllyMedia, $input->path));
            } catch (Throwable $error) {
                $this->logger->warning('No se pudo borrar la foto del almacenamiento', ['error' => $error->getMessage()]);
            }
        }

        return $result;
    }
}
