<?php

declare(strict_types=1);

namespace App\Http\Presenters;

use App\Application\ReadModels\AllyListItem;
use App\Application\ReadModels\AllyProfileView;
use App\Application\ReadModels\CourseView;
use App\Application\ReadModels\CuisineSummary;
use App\Application\ReadModels\DishView;
use App\Application\ReadModels\GuestEstimate;
use App\Application\ReadModels\PackageView;
use App\Application\ReadModels\ProfileVerification;
use App\Application\ReadModels\PublicSlug;
use App\Application\ReadModels\RatingSummary;
use App\Application\ReadModels\ReviewView;
use App\Application\ReadModels\ZoneSummary;
use App\Domain\Ally\VerificationCheck;
use App\Domain\Catalog\PackageInclusion;
use App\Domain\Catalog\PackageInclusions;
use App\Domain\Pricing\PriceRange;
use App\Domain\Pricing\PriceTier;
use App\Domain\Rules\BusinessRules;

/**
 * JSON del catálogo público (`src/application/read-models/catalog.ts`) y de las reglas de negocio de `GET /meta`. Mismas claves
 * que el TS, en el mismo orden; ninguna se omite (lo que no tiene valor va como `null`).
 */
final class CatalogPresenter
{
    /**
     * Tarjeta del catálogo (`AllyListItem`). Con un perfil completo devuelve solo los campos de la tarjeta.
     *
     * @return array<string, mixed>
     */
    public static function allyListItem(AllyListItem $ally): array
    {
        return [
            'id' => $ally->id,
            'slug' => $ally->slug,
            'type' => $ally->type->value,
            'displayName' => $ally->displayName,
            'headline' => Json::text($ally->headline),
            'avatarPath' => $ally->avatarPath,
            'zones' => array_map(self::zone(...), $ally->zones),
            'cuisines' => array_map(self::cuisine(...), $ally->cuisines),
            'rating' => $ally->rating === null ? null : self::rating($ally->rating),
            'priceRange' => $ally->priceRange === null ? null : self::priceRange($ally->priceRange),
            'guestEstimate' => $ally->guestEstimate === null ? null : self::guestEstimate($ally->guestEstimate),
        ];
    }

    /**
     * @param  list<AllyListItem>  $allies
     * @return list<array<string, mixed>>
     */
    public static function allyList(array $allies): array
    {
        return array_map(self::allyListItem(...), $allies);
    }

    /**
     * Perfil público (`AllyProfileView`): la tarjeta más biografía, galería, paquetes y reseñas, todo al mismo nivel.
     *
     * @return array<string, mixed>
     */
    public static function allyProfile(AllyProfileView $profile): array
    {
        return self::allyListItem($profile) + [
            'bio' => Json::text($profile->bio),
            'experienceYears' => $profile->experienceYears,
            'languages' => array_values($profile->languages),
            'galleryPaths' => array_values($profile->galleryPaths),
            'packages' => array_map(self::package(...), $profile->packages),
            'reviews' => array_map(self::review(...), $profile->reviews),
            'verification' => self::verification($profile->verification),
        ];
    }

    /**
     * Total estimado para los invitados del filtro (P-01), en centavos.
     *
     * @return array{guests: int, from: int, to: int}
     */
    public static function guestEstimate(GuestEstimate $estimate): array
    {
        return ['guests' => $estimate->guests, 'from' => $estimate->from->cents, 'to' => $estimate->to->cents];
    }

    /**
     * Qué se verificó (P-02): fecha de revisión y los puntos respaldados, nunca el dato.
     *
     * @return array{reviewedAt: ?string, checks: list<string>}
     */
    public static function verification(ProfileVerification $verification): array
    {
        return [
            'reviewedAt' => Json::date($verification->reviewedAt),
            'checks' => array_values(array_map(
                static fn (VerificationCheck $check): string => $check->value,
                $verification->checks,
            )),
        ];
    }

    /**
     * «Qué incluye / qué no» (P-01): todos los conceptos de la lista cerrada, en orden, con su valor.
     *
     * @return list<array{item: string, included: bool}>
     */
    public static function inclusions(PackageInclusions $inclusions): array
    {
        return array_map(
            static fn (PackageInclusion $item): array => ['item' => $item->value, 'included' => $inclusions->includes($item)],
            PackageInclusion::cases(),
        );
    }

    /** @return array{id: string, slug: string, name: string} */
    public static function zone(ZoneSummary $zone): array
    {
        return ['id' => $zone->id, 'slug' => $zone->slug, 'name' => $zone->name];
    }

    /** @return array{id: string, slug: string, name: array{es: string, en: string}} */
    public static function cuisine(CuisineSummary $cuisine): array
    {
        return ['id' => $cuisine->id, 'slug' => $cuisine->slug, 'name' => Json::text($cuisine->name)];
    }

    /** @return array{average: float, count: int} */
    public static function rating(RatingSummary $rating): array
    {
        return ['average' => $rating->average, 'count' => $rating->count];
    }

    /** @return array{from: int, to: int} */
    public static function priceRange(PriceRange $range): array
    {
        return ['from' => $range->from->cents, 'to' => $range->to->cents];
    }

    /** @return array<string, mixed> */
    public static function package(PackageView $package): array
    {
        return [
            'id' => $package->id,
            'name' => Json::text($package->name),
            'description' => Json::text($package->description),
            'pairing' => Json::textOrNull($package->pairing),
            'includedEquipment' => Json::textOrNull($package->includedEquipment),
            'durationMinutes' => $package->durationMinutes,
            'minGuests' => $package->minGuests,
            'maxGuests' => $package->maxGuests,
            'photoPath' => $package->photoPath,
            'courses' => array_map(self::course(...), $package->courses),
            'tiers' => array_map(self::tier(...), $package->tiers),
            'inclusions' => self::inclusions($package->inclusions),
            'inclusionsNote' => Json::textOrNull($package->inclusionsNote),
        ];
    }

    /** @return array<string, mixed> */
    public static function course(CourseView $course): array
    {
        return [
            'id' => $course->id,
            'position' => $course->position,
            'name' => Json::text($course->name),
            'mode' => $course->mode->value,
            'chooseCount' => $course->chooseCount,
            'dishes' => array_map(self::dish(...), $course->dishes),
        ];
    }

    /** @return array<string, mixed> */
    public static function dish(DishView $dish): array
    {
        return [
            'id' => $dish->id,
            'category' => $dish->category->value,
            'name' => Json::text($dish->name),
            'description' => Json::text($dish->description),
            'photoPath' => $dish->photoPath,
        ];
    }

    /** @return array{minGuests: int, maxGuests: int, pricePerPerson: int} */
    public static function tier(PriceTier $tier): array
    {
        return ['minGuests' => $tier->minGuests, 'maxGuests' => $tier->maxGuests, 'pricePerPerson' => $tier->pricePerPerson->cents];
    }

    /** @return array{rating: int, comment: ?string, reviewerName: string, createdAt: ?string} */
    public static function review(ReviewView $review): array
    {
        return [
            'rating' => $review->rating,
            'comment' => $review->comment,
            'reviewerName' => $review->reviewerName,
            'createdAt' => Json::date($review->createdAt),
        ];
    }

    /** @return array{type: string, slug: string, updatedAt: ?string} */
    public static function publicSlug(PublicSlug $slug): array
    {
        return ['type' => $slug->type->value, 'slug' => $slug->slug, 'updatedAt' => Json::date($slug->updatedAt)];
    }

    /**
     * `BusinessRules` con las mismas claves (camelCase) y anidación que `src/domain/rules/business-rules.ts`.
     *
     * @return array<string, mixed>
     */
    public static function businessRules(BusinessRules $rules): array
    {
        return [
            'commissionBps' => $rules->commissionBps,
            'minLeadTimeHours' => $rules->minLeadTimeHours,
            'responseWindowHours' => $rules->responseWindowHours,
            'urgentThresholdHours' => $rules->urgentThresholdHours,
            'urgentWindowHours' => $rules->urgentWindowHours,
            'payoutDelayHours' => $rules->payoutDelayHours,
            'claimWindowHours' => [
                'noncompliance' => $rules->claimWindowHours->noncompliance,
                'health' => $rules->claimWindowHours->health,
                'damage' => $rules->claimWindowHours->damage,
            ],
            'cancellation' => [
                'fullRefundMoreThanDays' => $rules->cancellation->fullRefundMoreThanDays,
                'partialRefundMoreThanDays' => $rules->cancellation->partialRefundMoreThanDays,
                'partialRefundBps' => $rules->cancellation->partialRefundBps,
                'rescheduleWindowMonths' => $rules->cancellation->rescheduleWindowMonths,
            ],
            'packages' => ['min' => $rules->packages->min, 'max' => $rules->packages->max],
            'ally' => [
                'minExperienceYears' => $rules->ally->minExperienceYears,
                'bioWords' => ['min' => $rules->ally->bioWords->min, 'max' => $rules->ally->bioWords->max],
                'minGalleryPhotos' => $rules->ally->minGalleryPhotos,
                'warningsBeforeRemoval' => $rules->ally->warningsBeforeRemoval,
            ],
            'gatewayFeeOnFulfilledBooking' => $rules->gatewayFeeOnFulfilledBooking->value,
            'refundProcessingBusinessDays' => [
                'min' => $rules->refundProcessingBusinessDays->min,
                'max' => $rules->refundProcessingBusinessDays->max,
            ],
            'operations' => [
                'reminderHours' => $rules->operations->reminderHours,
                'attendanceReminderHours' => $rules->operations->attendanceReminderHours,
                'checkInOpensMinutesBefore' => $rules->operations->checkInOpensMinutesBefore,
                'checkInClosesMinutesAfter' => $rules->operations->checkInClosesMinutesAfter,
            ],
        ];
    }
}
