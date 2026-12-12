<?php

declare(strict_types=1);

namespace App\Http\Requests\Panels;

use App\Application\Actor;
use App\Application\ReadModels\Panels\SeriesMetric;
use App\Application\UseCases\Panels\Admin\Granularity;
use App\Application\UseCases\Panels\Admin\TimeseriesInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** `GET /panel/admin/timeseries?metric&from&to&granularity`. */
final class TimeseriesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string|ValidationRule|\Stringable>> */
    public function rules(): array
    {
        return [
            'metric' => ['required', 'string', Rule::enum(SeriesMetric::class)],
            'granularity' => ['nullable', 'string', Rule::enum(Granularity::class)],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
        ];
    }

    public function toInput(Actor $actor): TimeseriesInput
    {
        $granularity = $this->validated('granularity');
        $from = $this->validated('from');
        $to = $this->validated('to');

        return new TimeseriesInput(
            actor: $actor,
            metric: SeriesMetric::from((string) $this->validated('metric')),
            granularity: is_string($granularity) ? Granularity::from($granularity) : Granularity::Day,
            from: is_string($from) ? $from : null,
            to: is_string($to) ? $to : null,
        );
    }
}
