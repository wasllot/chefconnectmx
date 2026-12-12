<?php

declare(strict_types=1);

namespace App\Http\Requests\Studio;

use App\Application\UseCases\Studio\SaveAvailabilityInput;
use App\Domain\Catalog\WeeklyWindow;

/**
 * `PUT /ally/availability`: `{ windows: [{ isoWeekday, startMinute, endMinute }], blockedDates: ['YYYY-MM-DD', …] }`. Días,
 * horas, empalmes y fechas reales los valida el dominio (`availability_invalid`).
 */
final class SaveAvailabilityRequest extends AllyRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'windows' => ['present', 'array', 'max:100'],
            'windows.*' => ['required', 'array'],
            'windows.*.isoWeekday' => ['required', ...self::intRules()],
            'windows.*.startMinute' => ['required', ...self::intRules()],
            'windows.*.endMinute' => ['required', ...self::intRules()],
            'blockedDates' => ['present', 'array', 'max:1000'],
            'blockedDates.*' => ['required', 'string', 'max:32'],
        ];
    }

    public function toInput(): SaveAvailabilityInput
    {
        $windows = [];
        $raw = $this->validated('windows');
        foreach (is_array($raw) ? $raw : [] as $window) {
            if (is_array($window)) {
                $windows[] = new WeeklyWindow(
                    (int) self::asString($window['isoWeekday'] ?? null),
                    (int) self::asString($window['startMinute'] ?? null),
                    (int) self::asString($window['endMinute'] ?? null),
                );
            }
        }

        return new SaveAvailabilityInput($this->actor(), $windows, self::asStrings($this->validated('blockedDates')));
    }
}
