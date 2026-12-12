<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Reglas de los metadatos SEO que van más allá de la forma (la forma la valida la petición HTTP). */
final class SeoMetaRules
{
    /** Tipos de schema.org que puede elegir el editor (el front arma el JSON-LD). */
    public const SCHEMA_TYPES = [
        'WebPage', 'AboutPage', 'ContactPage', 'FAQPage', 'CollectionPage', 'ItemList', 'Service', 'Person', 'Article', 'Organization',
    ];

    public const MAX_RELATED_KEYPHRASES = 4;

    public const MAX_SCHEMA_OVERRIDES_BYTES = 16384;

    public const MAX_SNAPSHOT_BYTES = 65536;

    /**
     * El canonical es opcional; si se da, debe ser una URL absoluta (http/https) de uno de los hosts del sitio.
     *
     * @param  list<string>  $siteHosts
     * @return Result<?string>
     */
    public static function canonical(?string $url, array $siteHosts): Result
    {
        $url = $url === null ? '' : Text::trim($url);
        if ($url === '') {
            return Result::ok(null);
        }
        $parts = parse_url($url);
        $scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';
        $host = is_array($parts) ? strtolower($parts['host'] ?? '') : '';
        if (mb_strlen($url) > 500 || ! in_array($scheme, ['http', 'https'], true) || ! in_array($host, $siteHosts, true)) {
            return CmsError::invalid('canonicalUrl', 'El canonical debe ser una URL absoluta de este sitio', 'invalid_canonical');
        }

        return Result::ok($url);
    }

    /** @return Result<?string> */
    public static function schemaType(?string $type): Result
    {
        if ($type === null || $type === '') {
            return Result::ok(null);
        }

        return in_array($type, self::SCHEMA_TYPES, true)
            ? Result::ok($type)
            : CmsError::invalid('schemaType', 'Tipo de schema no permitido: '.$type, 'invalid_schema_type', ['allowed' => self::SCHEMA_TYPES]);
    }

    /**
     * @param  list<string>  $phrases
     * @return Result<list<string>>
     */
    public static function relatedKeyphrases(array $phrases): Result
    {
        $clean = [];
        foreach ($phrases as $phrase) {
            $phrase = Text::trim($phrase);
            if ($phrase !== '' && ! in_array($phrase, $clean, true)) {
                $clean[] = $phrase;
            }
        }

        return count($clean) > self::MAX_RELATED_KEYPHRASES
            ? CmsError::invalid('relatedKeyphrases', 'Máximo '.self::MAX_RELATED_KEYPHRASES.' frases clave relacionadas', 'too_many_keyphrases')
            : Result::ok($clean);
    }

    /** @return Result<?int> */
    public static function score(?int $score, string $field): Result
    {
        return $score !== null && ($score < 0 || $score > 100)
            ? CmsError::invalid($field, 'El puntaje va de 0 a 100', 'invalid_score')
            : Result::ok($score);
    }

    /**
     * Un JSON (objeto) de tamaño acotado.
     *
     * @param  array<mixed>  $value
     * @return Result<array<string, mixed>>
     */
    public static function boundedObject(array $value, string $field, int $maxBytes): Result
    {
        if ($value !== [] && array_is_list($value)) {
            return CmsError::invalid($field, 'Debe ser un objeto', 'invalid_object');
        }
        $json = json_encode($value);
        if ($json === false || strlen($json) > $maxBytes) {
            return CmsError::invalid($field, 'Es demasiado grande (máximo '.intdiv($maxBytes, 1024).' KB)', 'too_large');
        }

        /** @var array<string, mixed> $value */
        return Result::ok($value);
    }

    /** Texto opcional: recortado; vacío = null. */
    public static function optionalText(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = Text::trim($value);

        return $value === '' ? null : $value;
    }
}
