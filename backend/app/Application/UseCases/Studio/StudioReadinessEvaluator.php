<?php

declare(strict_types=1);

namespace App\Application\UseCases\Studio;

use App\Application\Ports\StudioCourse;
use App\Application\Ports\StudioPackage;
use App\Application\Ports\StudioTier;
use App\Application\Ports\StudioView;
use App\Domain\Ally\PublishCandidate;
use App\Domain\Ally\PublishReadiness;
use App\Domain\Catalog\Course;
use App\Domain\Catalog\MenuPackage;
use App\Domain\Catalog\MenuPackageValidator;
use App\Domain\Pricing\PriceTier;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\Money;
use App\Domain\Shared\Text;

/** Aptitud del perfil para publicarse (`evaluateStudioReadiness` de `ally-studio.ts`). */
final class StudioReadinessEvaluator
{
    /**
     * Lista de verificación para publicar el perfil (flujo del aliado): se muestra en el panel y se exige al publicar. La
     * biografía que cuenta es la del idioma en que escribe el aliado (o, si está vacía, la que haya).
     */
    public static function evaluate(StudioView $view, BusinessRules $rules): StudioReadiness
    {
        $bio = Text::trim($view->bio->get($view->sourceLocale));
        if ($bio === '') {
            $bio = Text::trim($view->bio->es);
        }
        if ($bio === '') {
            $bio = Text::trim($view->bio->en);
        }

        $issues = PublishReadiness::evaluate(new PublishCandidate(
            bio: $bio,
            galleryPhotoCount: count($view->galleryPaths),
            activePackageCount: count($view->packages),
            zoneCount: count($view->zoneIds),
            hasPayoutAccount: $view->clabe !== null,
            availabilityWindowCount: count($view->windows),
        ), $rules);

        $invalidPackages = [];
        foreach ($view->packages as $package) {
            if (MenuPackageValidator::validate(self::asMenuPackage($package, $view->allyId))->isErr()) {
                $invalidPackages[] = $package->id;
            }
        }

        return new StudioReadiness($issues, $invalidPackages, $issues === [] && $invalidPackages === []);
    }

    /** El paquete del panel como `MenuPackage` del dominio, para validarlo con las mismas reglas que al guardarlo. */
    private static function asMenuPackage(StudioPackage $package, string $allyId): MenuPackage
    {
        return new MenuPackage(
            id: $package->id,
            allyId: $allyId,
            name: $package->name,
            description: $package->description,
            durationMinutes: $package->durationMinutes,
            minGuests: $package->minGuests,
            maxGuests: $package->maxGuests,
            courses: array_map(static fn (StudioCourse $course): Course => new Course(
                id: "{$package->id}-{$course->position}",
                position: $course->position,
                name: $course->name,
                mode: $course->mode,
                chooseCount: $course->chooseCount,
                options: $course->dishIds,
            ), $package->courses),
            tiers: array_map(static fn (StudioTier $tier): PriceTier => new PriceTier(
                $tier->minGuests,
                $tier->maxGuests,
                Money::fromCents($tier->priceCents),
            ), $package->tiers),
            active: true,
        );
    }
}
