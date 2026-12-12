<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Regla de dependencia entre capas (equivale a la regla de ESLint del front anterior). Lee los `use` y los nombres
 * totalmente calificados de cada archivo y falla si una capa importa lo que no debe:
 *
 *   Domain   → solo PHP estándar y Domain.
 *   Application → Domain y PSR-3 (`Psr\Log`); nunca Laravel, Infrastructure, Http ni Models.
 *   Http     → no toca repositorios ni la base de datos (habla con Application por casos de uso y lectores).
 */
final class ArchitectureTest extends TestCase
{
    /** @return array<string, array{string, list<string>}> capa → prefijos prohibidos */
    public static function layers(): array
    {
        return [
            'Domain' => ['Domain', ['Illuminate\\', 'Laravel\\', 'App\\Application\\', 'App\\Infrastructure\\', 'App\\Http\\', 'App\\Models\\', 'App\\Providers\\', 'Psr\\']],
            'Application' => ['Application', ['Illuminate\\', 'Laravel\\', 'App\\Infrastructure\\', 'App\\Http\\', 'App\\Models\\', 'App\\Providers\\']],
            'Http' => ['Http', ['App\\Infrastructure\\Persistence\\', 'Illuminate\\Support\\Facades\\DB', 'Illuminate\\Database\\']],
        ];
    }

    /**
     * @param  list<string>  $forbidden
     */
    #[DataProvider('layers')]
    public function test_cada_capa_respeta_la_regla_de_dependencia(string $directory, array $forbidden): void
    {
        $root = dirname(__DIR__, 2).'/app/'.$directory;
        if (! is_dir($root)) {
            $this->markTestSkipped("No existe app/{$directory}");
        }

        $violations = [];
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $code = (string) file_get_contents($file->getPathname());
            // Quita comentarios y docblocks: citar una clase en un comentario no es importarla.
            $code = (string) preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $code);
            preg_match_all('/^use\s+([^;{]+);/m', $code, $uses);
            foreach ($uses[1] as $imported) {
                foreach ($forbidden as $prefix) {
                    if (str_starts_with(ltrim($imported, '\\'), $prefix)) {
                        $violations[] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname())." importa {$imported}";
                    }
                }
            }
            // Nombres calificados sin `use` (p. ej. `\Illuminate\Support\Facades\DB::table(...)`).
            foreach ($forbidden as $prefix) {
                if (str_contains($code, '\\'.$prefix)) {
                    $violations[] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname())." usa \\{$prefix} sin importarlo";
                }
            }
            // En Domain y Application tampoco valen las funciones globales de Laravel.
            if (in_array($directory, ['Domain', 'Application'], true)
                && preg_match('/(?<!function )(?<![\w>:$])(config|app|env|now|today|logger|resolve|cache|event|dispatch)\s*\(/', $code, $match)) {
                $violations[] = str_replace(dirname(__DIR__, 2).'/', '', $file->getPathname())." llama a la función global {$match[1]}()";
            }
        }

        $this->assertSame([], $violations, "La capa {$directory} rompe la regla de dependencia:\n".implode("\n", $violations));
    }
}
