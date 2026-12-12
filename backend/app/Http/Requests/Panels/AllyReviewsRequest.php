<?php

declare(strict_types=1);

namespace App\Http\Requests\Panels;

use App\Application\Actor;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\UseCases\Panels\Ally\AllyReviewsInput;
use Illuminate\Foundation\Http\FormRequest;

/** `GET /panel/ally/reviews?page&perPage&rating&allyId`. */
final class AllyReviewsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'page' => ['nullable', 'integer', 'min:1'],
            'perPage' => ['nullable', 'integer', 'min:1', 'max:'.PageRequest::MAX_PER_PAGE],
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'allyId' => ['nullable', 'uuid'],
        ];
    }

    public function toInput(Actor $actor): AllyReviewsInput
    {
        $allyId = $this->validated('allyId');
        $rating = $this->validated('rating');

        return new AllyReviewsInput(
            actor: $actor,
            allyId: is_string($allyId) && $allyId !== '' ? strtolower($allyId) : null,
            rating: $rating === null ? null : (int) $rating,
            page: new PageRequest(
                page: (int) ($this->validated('page') ?? 1),
                perPage: (int) ($this->validated('perPage') ?? PageRequest::DEFAULT_PER_PAGE),
            ),
        );
    }
}
