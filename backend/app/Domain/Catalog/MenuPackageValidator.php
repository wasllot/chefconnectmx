<?php

declare(strict_types=1);

namespace App\Domain\Catalog;

use App\Domain\Booking\BookingSelection;
use App\Domain\Pricing\PriceTiers;
use App\Domain\Rules\BusinessRules;
use App\Domain\Shared\ErrorCode;
use App\Domain\Shared\Numbers;
use App\Domain\Shared\Result;

/** Validaciones de paquetes y de las elecciones del comensal (RF-04), equivale a `catalog/menu-package.ts`. */
final class MenuPackageValidator
{
    /**
     * Valida que un paquete esté bien armado y pueda publicarse: duración, rango de comensales, tiempos con
     * platillos, "elige N" coherente y escalones de precio que cubran todo el rango.
     *
     * @return Result<MenuPackage>
     */
    public static function validate(MenuPackage $package): Result
    {
        if ($package->durationMinutes <= 0) {
            return Result::fail(ErrorCode::PackageInvalid, 'La duración debe ser positiva');
        }
        if ($package->minGuests < 1 || $package->maxGuests < $package->minGuests) {
            return Result::fail(ErrorCode::PackageInvalid, 'El rango de comensales es inválido');
        }
        if ($package->courses === []) {
            return Result::fail(ErrorCode::PackageInvalid, 'El paquete necesita al menos un tiempo');
        }

        foreach ($package->courses as $course) {
            if ($course->options === []) {
                return Result::fail(ErrorCode::PackageInvalid, 'Cada tiempo necesita al menos un platillo', [
                    'course' => $course->id,
                ]);
            }
            if ($course->mode === CourseMode::ChooseN) {
                $n = $course->chooseCount;
                if ($n === null || $n < 1 || $n > count($course->options)) {
                    return Result::fail(ErrorCode::PackageInvalid, 'N debe estar entre 1 y el número de platillos', [
                        'course' => $course->id,
                    ]);
                }
            }
        }

        $tiers = PriceTiers::validate($package->tiers, $package->minGuests, $package->maxGuests);

        return $tiers->isOk() ? Result::ok($package) : $tiers;
    }

    /**
     * No se puede publicar un perfil con menos de 3 ni más de 4 paquetes activos (RF-04).
     *
     * @return Result<null>
     */
    public static function validateCount(int $activePackages, BusinessRules $rules): Result
    {
        $min = $rules->packages->min;
        $max = $rules->packages->max;

        return $activePackages >= $min && $activePackages <= $max
            ? Result::ok()
            : Result::fail(ErrorCode::PackageCountOutOfRange, "Se requieren de {$min} a {$max} paquetes", [
                'activePackages' => $activePackages,
                'min' => $min,
                'max' => $max,
            ]);
    }

    /**
     * Valida los platillos que eligió el comensal: en cada tiempo "elige N" deben ser
     * exactamente N, distintos y pertenecer a las opciones del tiempo. Los tiempos
     * "todo incluido" no requieren selección.
     *
     * @param  list<BookingSelection>  $selections
     * @return Result<list<BookingSelection>>
     */
    public static function validateSelections(MenuPackage $package, array $selections): Result
    {
        $courses = [];
        foreach ($package->courses as $course) {
            $courses[$course->id] = $course;
        }

        foreach ($selections as $selection) {
            $course = $courses[$selection->courseId] ?? null;
            if ($course === null || $course->mode !== CourseMode::ChooseN || ! in_array($selection->dishId, $course->options, true)) {
                return Result::fail(ErrorCode::SelectionInvalid, 'La selección no corresponde al paquete', [
                    'selection' => $selection,
                ]);
            }
        }

        foreach ($package->courses as $course) {
            if ($course->mode !== CourseMode::ChooseN) {
                continue;
            }
            $chosen = [];
            foreach ($selections as $selection) {
                if ($selection->courseId === $course->id) {
                    $chosen[] = $selection->dishId;
                }
            }
            if (count(array_unique($chosen)) !== count($chosen) || count($chosen) !== $course->chooseCount) {
                return Result::fail(
                    ErrorCode::SelectionInvalid,
                    'Debes elegir '.($course->chooseCount ?? 'null').' platillo(s) en este tiempo',
                    ['course' => $course->id, 'expected' => $course->chooseCount, 'received' => count($chosen)],
                );
            }
        }

        return Result::ok($selections);
    }

    /**
     * El número de comensales debe ser entero y estar dentro del rango del paquete.
     *
     * @return Result<int>
     */
    public static function validateGuestCount(MenuPackage $package, int|float $guests): Result
    {
        $count = Numbers::integerOrNull($guests);

        return $count !== null && $count >= $package->minGuests && $count <= $package->maxGuests
            ? Result::ok($count)
            : Result::fail(ErrorCode::GuestsOutOfRange, 'Número de comensales fuera del rango del paquete', [
                'guests' => $guests,
                'min' => $package->minGuests,
                'max' => $package->maxGuests,
            ]);
    }
}
