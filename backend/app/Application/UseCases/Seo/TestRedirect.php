<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Domain\Seo\Redirects\RedirectRules;
use App\Domain\Seo\Redirects\RedirectTrace;
use App\Domain\Shared\Locale;

/** Probador de redirecciones: la cadena completa desde una ruta y si hay bucle (§3.5.8). */
final class TestRedirect
{
    public function __construct(private readonly RedirectWriter $writer) {}

    public function execute(TestRedirectInput $input): RedirectTrace
    {
        $path = RedirectRules::normalizePath($input->path);
        $first = explode('/', ltrim($path, '/'), 2)[0];
        if ($input->locale !== null && Locale::tryFrom($first) === null) {
            $path = RedirectRules::normalizePath('/'.$input->locale->value.$path);
        }

        return $this->writer->engine()->trace($path);
    }
}
