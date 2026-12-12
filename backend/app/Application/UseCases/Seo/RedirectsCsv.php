<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Csv\Csv;
use App\Domain\Seo\Redirects\RedirectRule;

/**
 * Exportación de redirecciones en CSV. Las tres primeras columnas (`source,target,code`) son las de la importación, así que el
 * archivo exportado se puede volver a importar tal cual.
 */
final class RedirectsCsv
{
    /** @param  list<RedirectRule>  $rules */
    public static function build(array $rules): string
    {
        $rows = [['source', 'target', 'code', 'type', 'preserve_query', 'active', 'origin', 'hits', 'note']];
        foreach ($rules as $rule) {
            $rows[] = [
                $rule->sourcePath,
                $rule->target,
                $rule->statusCode,
                $rule->matchType->value,
                $rule->preserveQuery ? 1 : 0,
                $rule->isActive ? 1 : 0,
                $rule->origin->value,
                $rule->hits,
                $rule->note ?? '',
            ];
        }

        return Csv::toCsv($rows);
    }
}
