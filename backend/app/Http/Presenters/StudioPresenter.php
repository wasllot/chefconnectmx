<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\Ports\StudioCourse;
use App\Application\Ports\StudioDish;
use App\Application\Ports\StudioPackage;
use App\Application\Ports\StudioTier;
use App\Application\Ports\StudioView;
use App\Application\UseCases\Studio\SavedDish;
use App\Application\UseCases\Studio\SavedPackage;
use App\Application\UseCases\Studio\SavedPhoto;
use App\Application\UseCases\Studio\StudioChange;
use App\Application\UseCases\Studio\StudioReadiness;
use App\Domain\Catalog\WeeklyWindow;
use App\Domain\Pricing\PriceGuideline;

/**
 * JSON del panel del aliado: `StudioView` y `StudioPackage` de `src/application/ports/studio.ts` y `StudioReadiness` de
 * `ally-studio.ts`, con las mismas claves (camelCase) y en el mismo orden. Ninguna clave se omite (lo que no tiene valor va como
 * `null`), las listas siempre son arreglos, el dinero va en centavos enteros y las fechas en ISO‑8601 UTC.
 */
final class StudioPresenter
{
    /**
     * `GET /ally/studio`: `{ studio, readiness }` (ambos `null` si la cuenta no tiene perfil de aliado).
     *
     * @param  array{studio: ?StudioView, readiness: ?StudioReadiness}  $state
     * @return array{studio: ?array<string, mixed>, readiness: ?array<string, mixed>}
     */
    public static function state(array $state): array
    {
        return [
            'studio' => $state['studio'] === null ? null : self::studio($state['studio']),
            'readiness' => $state['readiness'] === null ? null : self::readiness($state['readiness']),
        ];
    }

    /**
     * `StudioView`. La CLABE va completa: el front solo muestra los últimos dígitos.
     *
     * @return array<string, mixed>
     */
    public static function studio(StudioView $view): array
    {
        return [
            'allyId' => $view->allyId,
            'userId' => $view->userId,
            'type' => $view->type->value,
            'slug' => $view->slug,
            'displayName' => $view->displayName,
            'status' => $view->status->value,
            'publishedAt' => Json::date($view->publishedAt),
            'reviewNote' => $view->reviewNote,
            'sourceLocale' => $view->sourceLocale->value,
            'headline' => Json::text($view->headline),
            'bio' => Json::text($view->bio),
            'experienceYears' => $view->experienceYears,
            'languages' => array_values($view->languages),
            'transport' => $view->transport,
            'certifications' => $view->certifications,
            'specialConditions' => $view->specialConditions,
            'maxEventsPerWeek' => $view->maxEventsPerWeek,
            'avatarPath' => $view->avatarPath,
            'galleryPaths' => array_values($view->galleryPaths),
            'clabe' => $view->clabe,
            'zoneIds' => array_values($view->zoneIds),
            'cuisineIds' => array_values($view->cuisineIds),
            'dishes' => array_values(array_map(self::dish(...), $view->dishes)),
            'packages' => array_values(array_map(self::package(...), $view->packages)),
            'windows' => array_values(array_map(self::window(...), $view->windows)),
            'blockedDates' => array_values($view->blockedDates),
            'guidelines' => array_values(array_map(self::guideline(...), $view->guidelines)),
        ];
    }

    /** @return array{issues: list<string>, invalidPackages: list<string>, ready: bool} */
    public static function readiness(StudioReadiness $readiness): array
    {
        return [
            'issues' => $readiness->issueCodes(),
            'invalidPackages' => array_values($readiness->invalidPackages),
            'ready' => $readiness->ready,
        ];
    }

    /** @return array<string, mixed> */
    public static function dish(StudioDish $dish): array
    {
        return [
            'id' => $dish->id,
            'category' => $dish->category->value,
            'name' => Json::text($dish->name),
            'description' => Json::text($dish->description),
            'photoPath' => $dish->photoPath,
        ];
    }

    /** @return array<string, mixed> */
    public static function package(StudioPackage $package): array
    {
        return [
            'id' => $package->id,
            'position' => $package->position,
            'name' => Json::text($package->name),
            'description' => Json::text($package->description),
            'pairing' => Json::text($package->pairing),
            'includedEquipment' => Json::text($package->includedEquipment),
            'durationMinutes' => $package->durationMinutes,
            'minGuests' => $package->minGuests,
            'maxGuests' => $package->maxGuests,
            'photoPath' => $package->photoPath,
            'hasBookings' => $package->hasBookings,
            'courses' => array_values(array_map(self::course(...), $package->courses)),
            'tiers' => array_values(array_map(self::tier(...), $package->tiers)),
            'inclusions' => CatalogPresenter::inclusions($package->inclusions),
            'inclusionsNote' => Json::text($package->inclusionsNote),
        ];
    }

    /** @return array<string, mixed> */
    public static function course(StudioCourse $course): array
    {
        return [
            'position' => $course->position,
            'name' => Json::text($course->name),
            'mode' => $course->mode->value,
            'chooseCount' => $course->chooseCount,
            'dishIds' => array_values($course->dishIds),
        ];
    }

    /** @return array{minGuests: int, maxGuests: int, priceCents: int} */
    public static function tier(StudioTier $tier): array
    {
        return ['minGuests' => $tier->minGuests, 'maxGuests' => $tier->maxGuests, 'priceCents' => $tier->priceCents];
    }

    /** @return array{isoWeekday: int, startMinute: int, endMinute: int} */
    public static function window(WeeklyWindow $window): array
    {
        return ['isoWeekday' => $window->isoWeekday, 'startMinute' => $window->startMinute, 'endMinute' => $window->endMinute];
    }

    /** @return array{allyType: string, packageKind: string, suggestedMin: int, suggestedMax: int} */
    public static function guideline(PriceGuideline $guideline): array
    {
        return [
            'allyType' => $guideline->allyType->value,
            'packageKind' => $guideline->packageKind,
            'suggestedMin' => $guideline->suggestedMin->cents,
            'suggestedMax' => $guideline->suggestedMax->cents,
        ];
    }

    /** @return array{unpublished: bool} */
    public static function change(StudioChange $change): array
    {
        return ['unpublished' => $change->unpublished];
    }

    /** @return array{dishId: string} */
    public static function savedDish(SavedDish $dish): array
    {
        return ['dishId' => $dish->dishId];
    }

    /** @return array{packageId: string} */
    public static function savedPackage(SavedPackage $package): array
    {
        return ['packageId' => $package->packageId];
    }

    /** @return array{path: string} */
    public static function savedPhoto(SavedPhoto $photo): array
    {
        return ['path' => $photo->path];
    }
}
