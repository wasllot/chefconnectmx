<?php

declare(strict_types=1);

namespace App\Infrastructure\Cms;

use App\Application\Ports\Cms\HtmlSanitizer;
use Mews\Purifier\Purifier;

/**
 * Saneado del texto enriquecido con HTMLPurifier (`mews/purifier`, usado como biblioteca sin modificar). Lista blanca: párrafos,
 * énfasis, listas, subtítulos h2–h6, citas, código y enlaces; enlaces solo `https:`, `mailto:`, `tel:` o relativos, con
 * `target="_blank"` permitido (se le agrega `rel="noopener noreferrer"`). Sin estilos, clases, ids, scripts, iframes ni eventos.
 */
final class PurifierHtmlSanitizer implements HtmlSanitizer
{
    /** @var array<string, mixed> */
    private const SETTINGS = [
        'HTML.Doctype' => 'HTML 4.01 Transitional',
        'HTML.Allowed' => 'p,br,strong,b,em,i,u,s,sub,sup,a[href|title|target|rel],ul,ol,li,h2,h3,h4,h5,h6,blockquote,code,pre,hr,span',
        'Attr.AllowedFrameTargets' => ['_blank'],
        'Attr.AllowedRel' => ['nofollow', 'noopener', 'noreferrer', 'sponsored', 'ugc'],
        'HTML.TargetNoopener' => true,
        'HTML.TargetNoreferrer' => true,
        'URI.AllowedSchemes' => ['https' => true, 'mailto' => true, 'tel' => true],
        'CSS.AllowedProperties' => [],
        'AutoFormat.AutoParagraph' => false,
        'AutoFormat.RemoveEmpty' => false,
        'Core.EscapeInvalidTags' => false,
    ];

    public function __construct(private readonly Purifier $purifier) {}

    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $clean = $this->purifier->clean($html, self::SETTINGS);

        return is_string($clean) ? $clean : '';
    }
}
