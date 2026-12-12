<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

/**
 * Saneado del HTML de los textos enriquecidos al guardar (lista blanca de etiquetas; enlaces solo https:, mailto:, tel: o
 * relativos; sin estilos, scripts ni eventos). El front vuelve a sanear al pintar.
 */
interface HtmlSanitizer
{
    public function sanitize(string $html): string;
}
