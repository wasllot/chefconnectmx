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

/** Foto de perfil del aliado: reemplaza a la anterior y borra el archivo viejo (de mejor esfuerzo). */
final readonly class SetAvatar
{
    public function __construct(
        private UnitOfWork $uow,
        private IdGenerator $ids,
        private FileStorage $storage,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<SavedPhoto> */
    public function execute(SetAvatarInput $input): Result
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
        $view = $own->value();

        $path = "{$input->actor->userId}/avatar-{$this->ids->uuid()}.{$upload->extension}";
        try {
            $this->storage->upload(new StoredFile(StorageBucket::AllyMedia, $path), $input->file->data, $upload->contentType);
        } catch (Throwable $error) {
            $this->logger->error('No se pudo subir la foto de perfil', ['error' => $error->getMessage()]);

            return Result::fail(ErrorCode::UploadFailed, 'No se pudo guardar la foto');
        }

        $this->uow->run(static function (Repositories $repositories) use ($view, $path): void {
            $repositories->studio->setMedia($view->allyId, avatarPath: $path);
        });
        if ($view->avatarPath !== null && $view->avatarPath !== '') {
            try {
                $this->storage->remove(new StoredFile(StorageBucket::AllyMedia, $view->avatarPath));
            } catch (Throwable) {
                // La foto nueva ya quedó guardada: el archivo viejo que no se pudo borrar solo ocupa espacio.
            }
        }

        return Result::ok(new SavedPhoto($path));
    }
}
