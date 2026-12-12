<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\ProfilePatch;
use App\Application\Ports\Repositories;
use App\Application\Ports\TranslationService;
use App\Application\Ports\UnitOfWork;
use App\Application\ReadModels\CatalogReader;
use App\Application\ReadModels\CuisineSummary;
use App\Application\ReadModels\ZoneSummary;
use App\Application\Translation\TextFields;
use App\Application\Translation\Translations;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/**
 * El aliado edita su perfil público: frase, biografía, idiomas, transporte, certificaciones, condiciones especiales, máximo de
 * eventos por semana, zonas y estilos de cocina. El idioma que deja vacío se completa con traducción asistida (mejor esfuerzo).
 */
final readonly class UpdateAllyProfile
{
    private const MIN_EVENTS_PER_WEEK = 1;

    private const MAX_EVENTS_PER_WEEK = 14;

    public function __construct(
        private UnitOfWork $uow,
        private BusinessRules $rules,
        private CatalogReader $catalog,
        private TranslationService $translator,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<StudioChange> */
    public function execute(UpdateAllyProfileInput $input): Result
    {
        if ($input->maxEventsPerWeek < self::MIN_EVENTS_PER_WEEK || $input->maxEventsPerWeek > self::MAX_EVENTS_PER_WEEK) {
            return Result::fail(ErrorCode::ValidationFailed, 'El máximo de eventos por semana debe ser de 1 a 14');
        }

        $zoneIds = array_values(array_unique($input->zoneIds));
        $cuisineIds = array_values(array_unique($input->cuisineIds));
        $knownZones = array_map(static fn (ZoneSummary $zone): string => $zone->id, $this->catalog->listZones());
        $knownCuisines = array_map(static fn (CuisineSummary $cuisine): string => $cuisine->id, $this->catalog->listCuisines());
        if (array_diff($zoneIds, $knownZones) !== [] || array_diff($cuisineIds, $knownCuisines) !== []) {
            return Result::fail(ErrorCode::ValidationFailed, 'Zona o estilo desconocido');
        }

        $texts = Translations::complete(
            $this->translator,
            $this->logger,
            new TextFields([
                'headline' => StudioText::localized($input->headline, 160),
                'bio' => StudioText::localized($input->bio, 1500),
            ]),
            $input->sourceLocale,
            $input->retranslate,
        );

        return $this->uow->run(function (Repositories $repositories) use ($input, $texts, $zoneIds, $cuisineIds): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            $allyId = $own->value()->allyId;

            $repositories->studio->updateProfile($allyId, new ProfilePatch(
                sourceLocale: $input->sourceLocale,
                headline: $texts->get('headline'),
                bio: $texts->get('bio'),
                languages: StudioText::languages($input->languages),
                transport: StudioText::optional($input->transport, 200),
                certifications: StudioText::optional($input->certifications, 500),
                specialConditions: StudioText::optional($input->specialConditions, 500),
                maxEventsPerWeek: $input->maxEventsPerWeek,
            ));
            $repositories->studio->setZones($allyId, $zoneIds);
            $repositories->studio->setCuisines($allyId, $cuisineIds);

            return Result::ok(new StudioChange(StudioAccess::unpublishIfIncomplete($repositories, $input->actor, $this->rules)));
        });
    }
}
