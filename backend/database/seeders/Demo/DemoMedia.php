<?php

declare(strict_types=1);

namespace Database\Seeders\Demo;

use Illuminate\Contracts\Filesystem\Filesystem;

/**
 * Imágenes de relleno (degradados dorado y carbón de 48×36 px, PNG) para la galería de los aliados de demostración (las mismas
 * de `src/infrastructure/dev/demo-media.ts`). Sin ellas los perfiles de demostración no cumplirían la lista de verificación de
 * publicación (mínimo 3 fotos) y quedarían despublicados en cuanto su aliado guardara un cambio.
 */
final class DemoMedia
{
    private const PLACEHOLDER_PNG_BASE64 = [
        'iVBORw0KGgoAAAANSUhEUgAAADAAAAAkCAIAAABAJy5dAAAA1UlEQVR42s3CvUqCAQBA0ftsDQ0NLQ0NDg0ODS4ODQ0NDg0uQgVCBUIFQgiKfJiYYZKhhv0YioiJGKIlUoT0Ar7GPRz+F11Vlt9tVf5mz6r8Tpqq/IxrqixG96rMP8qqfPWLqkx7gSqTTk6Vz3ZGlfFrWpVR61KVYTOlyqB+pkq/llSlVz1WpVtJqNIpx1V5Lx2q8nYTU+UlOFClld9X5Sm7p0ojE1Wlfh1R5TG9q8rDVViV6sWOKpVUSJW7821Vbk+3VCklN1UpnmyoUjhaVyVIrKmuAO5/JjOmRVZ1AAAAAElFTkSuQmCC',
        'iVBORw0KGgoAAAANSUhEUgAAADAAAAAkCAIAAABAJy5dAAAAsElEQVR42s3CCXLBAABA0X8VHYYKIYQQYk/Fvg+j007vf4pe47953N9/qtxev6pcnj+qnB/fqhzvb1UO15cqu8tTle3poUpxvKmy3l9VyXdnVVabkyrL4qDK/GuvyizfqjJZFqpki7Uqo1muSjpdqTLIFqok47kqvXSqSjzMVOkkY1WifqpKOx6qEnYTVZpRX5WgHatSDzuq1JqRKtWgpUqlHqpSrjVU+agGqpQqn6r/PT0GLKdfJUIAAAAASUVORK5CYII=',
        'iVBORw0KGgoAAAANSUhEUgAAADAAAAAkCAIAAABAJy5dAAAA0klEQVR42s3C7UYDAABA0fs0icTETCQmkpEpYyplTNOmaWmW9WGzSVNKKcUYY1OKMcYY+zHGiOhHxN6m17jHYTo8V+VvUFTlt19Q5aeXV+W7e6zKV+dIlcnnoSrj94wqo/aBKsPmviqDRlKVfj2hSu91T5Xu844qncctVT7u46q83cZUadU2VWleRVVpVNZVqZciqrxcrKnyVFxV5aGwosrdSViVm9yyKtfZJVWq6UVVyqmQKpfJoCpniQVVTncDquS351XJxedUycZmVclszKj+A0dP7ejLAYuNAAAAAElFTkSuQmCC',
    ];

    /**
     * Rutas (dentro del disco público `ally-media`) de las fotos de galería de un aliado de demostración.
     *
     * @return list<string>
     */
    public static function galleryPaths(string $slug): array
    {
        $paths = [];
        foreach (array_keys(self::PLACEHOLDER_PNG_BASE64) as $index) {
            $paths[] = "demo/{$slug}/gallery-".($index + 1).'.png';
        }

        return $paths;
    }

    /**
     * Escribe las fotos de relleno de los aliados en el disco (idempotente: no pisa lo que ya existe).
     *
     * @param  list<string>  $slugs
     */
    public static function seed(Filesystem $disk, array $slugs): void
    {
        foreach ($slugs as $slug) {
            foreach (self::galleryPaths($slug) as $index => $path) {
                if ($disk->exists($path)) {
                    continue;
                }
                $disk->put($path, (string) base64_decode(self::PLACEHOLDER_PNG_BASE64[$index], true));
            }
        }
    }
}
