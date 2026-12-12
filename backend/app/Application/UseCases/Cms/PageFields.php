<?php

declare(strict_types=1);

namespace App\Application\UseCases\Cms;

use App\Application\Ports\Cms\PageRepository;
use App\Domain\Cms\CmsError;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Validaciones de los datos de una página compartidas por crear, editar y duplicar. */
final class PageFields
{
    public const MAX_TITLE = 160;

    /** Niveles máximos de páginas madre (migas de pan). */
    private const MAX_ANCESTORS = 10;

    /** @return Result<string> */
    public static function title(string $title): Result
    {
        $title = Text::trim($title);

        return $title === '' || mb_strlen($title) > self::MAX_TITLE
            ? CmsError::invalid('title', 'El título es obligatorio (hasta '.self::MAX_TITLE.' caracteres)', 'invalid_title')
            : Result::ok($title);
    }

    /**
     * La página madre (para las migas de pan): debe existir, no estar archivada, ser del mismo idioma y no formar un ciclo.
     *
     * @return Result<?string>
     */
    public static function parent(PageRepository $pages, ?string $parentId, ?string $selfId, Locale $locale): Result
    {
        if ($parentId === null || $parentId === '') {
            return Result::ok(null);
        }
        $current = $pages->find($parentId);
        if ($current === null || $current->isArchived() || $current->locale !== $locale) {
            return CmsError::invalid('parentId', 'La página madre no existe o es de otro idioma', 'invalid_parent');
        }
        for ($depth = 0; $current !== null; $depth++) {
            if ($current->id === $selfId || $depth >= self::MAX_ANCESTORS) {
                return CmsError::invalid('parentId', 'Esa página madre formaría un ciclo', 'parent_cycle');
            }
            $current = $current->parentId === null ? null : $pages->find($current->parentId);
        }

        return Result::ok($parentId);
    }
}
