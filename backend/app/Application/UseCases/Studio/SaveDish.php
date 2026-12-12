<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\DishDraft;
use App\Application\Ports\IdGenerator;
use App\Application\Ports\Repositories;
use App\Application\Ports\TranslationService;
use App\Application\Ports\UnitOfWork;
use App\Application\Translation\TextFields;
use App\Application\Translation\Translations;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/** Crea o edita un platillo (o bebida) del aliado; el idioma vacío se completa con traducción asistida. */
final readonly class SaveDish
{
    public function __construct(
        private UnitOfWork $uow,
        private IdGenerator $ids,
        private TranslationService $translator,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<SavedDish> */
    public function execute(SaveDishInput $input): Result
    {
        $name = StudioText::localized($input->name, 120);
        if (! StudioText::hasText($name)) {
            return Result::fail(ErrorCode::ValidationFailed, 'El platillo necesita un nombre');
        }

        $texts = Translations::complete(
            $this->translator,
            $this->logger,
            new TextFields(['name' => $name, 'description' => StudioText::localized($input->description, 500)]),
            $input->sourceLocale,
            $input->retranslate,
        );

        return $this->uow->run(function (Repositories $repositories) use ($input, $texts): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }

            $dishId = $repositories->studio->upsertDish(
                $own->value()->allyId,
                new DishDraft(
                    id: $input->dishId,
                    category: $input->category,
                    name: $texts->get('name'),
                    description: $texts->get('description'),
                ),
                $this->ids->uuid(),
            );

            return $dishId === null
                ? Result::fail(ErrorCode::NotFound, 'El platillo no existe')
                : Result::ok(new SavedDish($dishId));
        });
    }
}
