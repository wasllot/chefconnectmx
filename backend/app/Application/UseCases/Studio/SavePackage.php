<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\IdGenerator;
use App\Application\Ports\PackageDraft;
use App\Application\Ports\PackageDraftCourse;
use App\Application\Ports\Repositories;
use App\Application\Ports\StudioDish;
use App\Application\Ports\StudioPackage;
use App\Application\Ports\StudioTier;
use App\Application\Ports\StudioView;
use App\Application\Ports\TranslationService;
use App\Application\Ports\UnitOfWork;
use App\Application\Translation\TextFields;
use App\Application\Translation\Translations;
use App\Domain\Catalog\Course;
use App\Domain\Catalog\CourseMode;
use App\Domain\Catalog\MenuPackage;
use App\Domain\Catalog\MenuPackageValidator;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Pricing\PriceTier;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\LocalizedText;
use App\Domain\Shared\Money;
use App\Domain\Shared\Result;
use Psr\Log\LoggerInterface;

/**
 * Crea o edita un paquete (RF-04, RF-05): nombre, tiempos ("todo incluido" o "elige N de M"), platillos, duración, rango de
 * comensales, escalones de precio fijo por persona y «qué incluye / qué no» (P-01). Un paquete que ya tiene reservas se
 * conserva intacto y se reemplaza por uno nuevo, de modo que lo contratado nunca cambia después del pago.
 *
 * Si la petición no trae las inclusiones (un cliente anterior), se conservan las del paquete que se edita o, si es nuevo, se
 * usa el reparto estándar del tipo de aliado; lo mismo con su nota.
 *
 * A diferencia del TS, solo se edita un paquete ACTIVO del aliado: con el id de uno archivado se respondía como si existiera
 * (el repositorio lo reactivaba o lo versionaba) y así se podía revivir un paquete viejo y pasar del máximo de 4 activos.
 */
final readonly class SavePackage
{
    /** Largo máximo de la nota sobre lo que incluye, por idioma. */
    private const INCLUSIONS_NOTE_MAX = 300;

    public function __construct(
        private UnitOfWork $uow,
        private BusinessRules $rules,
        private IdGenerator $ids,
        private TranslationService $translator,
        private LoggerInterface $logger,
    ) {}

    /** @return Result<SavedPackage> */
    public function execute(SavePackageInput $input): Result
    {
        $fields = [
            'name' => StudioText::localized($input->name, 120),
            'description' => StudioText::localized($input->description, 600),
            'pairing' => StudioText::localized($input->pairing, 300),
            'includedEquipment' => StudioText::localized($input->includedEquipment, 300),
        ];
        if ($input->inclusionsNote !== null) {
            $fields['inclusionsNote'] = StudioText::localized($input->inclusionsNote, self::INCLUSIONS_NOTE_MAX);
        }
        foreach ($input->courses as $index => $course) {
            $fields["course{$index}"] = StudioText::localized($course->name, 80);
        }
        if (! StudioText::hasText($fields['name'])) {
            return Result::fail(ErrorCode::ValidationFailed, 'El paquete necesita un nombre');
        }

        $texts = Translations::complete(
            $this->translator,
            $this->logger,
            new TextFields($fields),
            $input->sourceLocale,
            $input->retranslate,
        )->all();

        return $this->uow->run(function (Repositories $repositories) use ($input, $texts): Result {
            $own = StudioAccess::own($repositories, $input->actor);
            if ($own->isErr()) {
                return $own;
            }
            $view = $own->value();

            $current = $input->packageId === null ? null : self::activePackage($view, $input->packageId);
            if ($input->packageId !== null && $current === null) {
                return Result::fail(ErrorCode::NotFound, 'El paquete no existe');
            }
            if ($input->packageId === null && count($view->packages) >= $this->rules->packages->max) {
                return Result::fail(
                    ErrorCode::PackageCountOutOfRange,
                    "Un perfil admite como máximo {$this->rules->packages->max} paquetes activos",
                );
            }
            $knownDishes = array_map(static fn (StudioDish $dish): string => $dish->id, $view->dishes);
            foreach ($input->courses as $course) {
                if (array_diff($course->dishIds, $knownDishes) !== []) {
                    return Result::fail(ErrorCode::PackageInvalid, 'Un tiempo usa un platillo que no existe');
                }
            }

            $draft = $this->draft(
                $input,
                $texts,
                $input->inclusions ?? $current->inclusions ?? PackageInclusions::standardFor($view->type),
                $texts['inclusionsNote'] ?? $current->inclusionsNote ?? new LocalizedText('', ''),
            );

            // Validación completa con las reglas del dominio (tiempos, "elige N", escalones sin huecos ni traslapes).
            $valid = MenuPackageValidator::validate(self::asMenuPackage($draft, $view->allyId));
            if ($valid->isErr()) {
                return $valid;
            }

            $savedId = $repositories->studio->savePackage($view->allyId, $draft);
            if ($savedId === null) {
                return Result::fail(ErrorCode::NotFound, 'El paquete no existe');
            }
            StudioAccess::unpublishIfIncomplete($repositories, $input->actor, $this->rules);

            return Result::ok(new SavedPackage($savedId));
        });
    }

    private static function activePackage(StudioView $view, string $packageId): ?StudioPackage
    {
        foreach ($view->packages as $package) {
            if ($package->id === $packageId) {
                return $package;
            }
        }

        return null;
    }

    /**
     * @param  array<string, LocalizedText>  $texts  Textos ya completados en ambos idiomas (`name`, …, `course0`, `course1`…).
     */
    private function draft(
        SavePackageInput $input,
        array $texts,
        PackageInclusions $inclusions,
        LocalizedText $inclusionsNote,
    ): PackageDraft {
        $id = $input->packageId ?? $this->ids->uuid();
        $replacementId = $this->ids->uuid();

        $courses = [];
        foreach ($input->courses as $index => $course) {
            $courses[] = new PackageDraftCourse(
                id: $this->ids->uuid(),
                name: $texts["course{$index}"] ?? $course->name,
                mode: $course->mode,
                chooseCount: $course->mode === CourseMode::ChooseN ? $course->chooseCount : null,
                dishIds: array_values(array_unique($course->dishIds)),
            );
        }

        return new PackageDraft(
            existingId: $input->packageId,
            id: $id,
            replacementId: $replacementId,
            name: $texts['name'],
            description: $texts['description'],
            pairing: $texts['pairing'],
            includedEquipment: $texts['includedEquipment'],
            durationMinutes: $input->durationMinutes,
            minGuests: $input->minGuests,
            maxGuests: $input->maxGuests,
            courses: $courses,
            tiers: $input->tiers,
            inclusions: $inclusions,
            inclusionsNote: $inclusionsNote,
        );
    }

    private static function asMenuPackage(PackageDraft $draft, string $allyId): MenuPackage
    {
        $courses = [];
        foreach ($draft->courses as $index => $course) {
            $courses[] = new Course(
                id: $course->id,
                position: $index + 1,
                name: $course->name,
                mode: $course->mode,
                chooseCount: $course->chooseCount,
                options: $course->dishIds,
            );
        }

        return new MenuPackage(
            id: $draft->id,
            allyId: $allyId,
            name: $draft->name,
            description: $draft->description,
            durationMinutes: $draft->durationMinutes,
            minGuests: $draft->minGuests,
            maxGuests: $draft->maxGuests,
            courses: $courses,
            tiers: array_map(static fn (StudioTier $tier): PriceTier => new PriceTier(
                $tier->minGuests,
                $tier->maxGuests,
                Money::fromCents($tier->priceCents),
            ), $draft->tiers),
            active: true,
        );
    }
}
