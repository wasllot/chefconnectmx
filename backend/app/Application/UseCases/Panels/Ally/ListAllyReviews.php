<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Ally;

use App\Application\ReadModels\Panels\AllyPanelReader;
use App\Application\ReadModels\Panels\AllyReviewRow;
use App\Application\ReadModels\Panels\Page;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * `GET /panel/ally/reviews`: las reseñas del aliado (visibles y ocultas, las más recientes primero) y el resumen de las visibles.
 * Por privacidad, el autor se muestra como nombre + inicial del apellido ("Valeria M.").
 */
final readonly class ListAllyReviews
{
    public function __construct(
        private AllyPanelAccess $access,
        private AllyPanelReader $panel,
    ) {}

    /** @return Result<AllyReviews> */
    public function execute(AllyReviewsInput $input): Result
    {
        $resolved = $this->access->resolve($input->actor, $input->allyId);
        if ($resolved->isErr()) {
            return $resolved;
        }
        $allyId = $resolved->value()->allyId;
        $page = $this->panel->reviews($allyId, $input->rating, $input->page);

        $items = array_map(static fn (AllyReviewRow $row): AllyReviewRow => new AllyReviewRow(
            id: $row->id,
            folio: $row->folio,
            reviewerName: self::shortName($row->reviewerName),
            rating: $row->rating,
            comment: $row->comment,
            visible: $row->visible,
            createdAt: $row->createdAt,
        ), $page->items);

        return Result::ok(new AllyReviews(
            new Page($items, $page->total, $page->page, $page->perPage),
            $this->panel->reviewSummary($allyId),
        ));
    }

    /** "Valeria Moreno Díaz" → "Valeria M."; un solo nombre queda igual. */
    public static function shortName(string $fullName): string
    {
        $parts = preg_split('/\s+/u', Text::trim($fullName)) ?: [];
        $parts = array_values(array_filter($parts, static fn (string $part): bool => $part !== ''));
        if (count($parts) < 2) {
            return $parts[0] ?? '';
        }

        return $parts[0].' '.mb_strtoupper(mb_substr($parts[1], 0, 1)).'.';
    }
}
