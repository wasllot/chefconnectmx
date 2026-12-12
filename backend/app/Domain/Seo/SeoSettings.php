<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Cms\CmsError;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/**
 * Ajustes SEO del sitio (tabla `seo_settings`, una fila por clave): nombre del sitio, separador de títulos, imagen para compartir
 * por defecto, datos de `Organization`, texto extra de `robots.txt`, `llms.txt` y verificaciones de buscadores.
 */
final readonly class SeoSettings
{
    public const KEYS = ['siteName', 'separator', 'defaultOgImageMediaId', 'organization', 'robotsTxt', 'llmsTxt', 'verification'];

    private const ORGANIZATION_KEYS = ['name', 'legalName', 'url', 'logoMediaId', 'sameAs', 'email', 'phone'];

    /**
     * @param  array{name: string, legalName: string, url: string, logoMediaId: ?string, sameAs: list<string>, email: string, phone: string}  $organization
     * @param  array<string, string>  $verification  Buscador (`google`, `bing`…) → código de verificación.
     */
    public function __construct(
        public string $siteName,
        public string $separator,
        public ?string $defaultOgImageMediaId,
        public array $organization,
        public string $robotsTxt,
        public string $llmsTxt,
        public array $verification,
    ) {}

    /** Valores de fábrica (la marca se escribe `ChefConnectMX`, docs/BRAND-AND-SEO.md). */
    public static function defaults(): self
    {
        return new self(
            siteName: 'ChefConnectMX',
            separator: '·',
            defaultOgImageMediaId: null,
            organization: ['name' => 'ChefConnectMX', 'legalName' => '', 'url' => '', 'logoMediaId' => null, 'sameAs' => [], 'email' => '', 'phone' => ''],
            robotsTxt: '',
            llmsTxt: '',
            verification: ['google' => '', 'bing' => ''],
        );
    }

    /**
     * Ajustes guardados (clave → valor) sobre los de fábrica. Lo que no tenga la forma esperada se ignora.
     *
     * @param  array<string, mixed>  $stored
     */
    public static function fromStored(array $stored): self
    {
        $result = self::defaults()->apply(array_intersect_key($stored, array_flip(self::KEYS)));
        if ($result->isOk()) {
            return $result->value();
        }
        // Si algo guardado quedó inválido (edición manual de la base), se aplica clave por clave.
        $settings = self::defaults();
        foreach (self::KEYS as $key) {
            if (array_key_exists($key, $stored)) {
                $one = $settings->apply([$key => $stored[$key]]);
                $settings = $one->isOk() ? $one->value() : $settings;
            }
        }

        return $settings;
    }

    /** @return array<string, mixed> */
    public function toMap(): array
    {
        return [
            'siteName' => $this->siteName,
            'separator' => $this->separator,
            'defaultOgImageMediaId' => $this->defaultOgImageMediaId,
            'organization' => $this->organization,
            'robotsTxt' => $this->robotsTxt,
            'llmsTxt' => $this->llmsTxt,
            'verification' => $this->verification,
        ];
    }

    /**
     * Aplica cambios parciales (solo las claves presentes) y valida.
     *
     * @param  array<string, mixed>  $changes
     * @return Result<self>
     */
    public function apply(array $changes): Result
    {
        foreach (array_keys($changes) as $key) {
            if (! in_array($key, self::KEYS, true)) {
                return CmsError::invalid((string) $key, "Ajuste desconocido: {$key}", 'unknown_setting');
            }
        }

        $siteName = $this->siteName;
        if (array_key_exists('siteName', $changes)) {
            $siteName = is_string($changes['siteName']) ? Text::trim($changes['siteName']) : '';
            if ($siteName === '' || mb_strlen($siteName) > 60) {
                return CmsError::invalid('siteName', 'El nombre del sitio es obligatorio (hasta 60 caracteres)', 'invalid_setting');
            }
        }
        $separator = $this->separator;
        if (array_key_exists('separator', $changes)) {
            $separator = is_string($changes['separator']) ? Text::trim($changes['separator']) : '';
            if ($separator === '' || mb_strlen($separator) > 3) {
                return CmsError::invalid('separator', 'El separador es obligatorio (hasta 3 caracteres)', 'invalid_setting');
            }
        }
        $ogImage = $this->defaultOgImageMediaId;
        if (array_key_exists('defaultOgImageMediaId', $changes)) {
            $value = $changes['defaultOgImageMediaId'];
            if ($value !== null && (! is_string($value) || strlen($value) > 36)) {
                return CmsError::invalid('defaultOgImageMediaId', 'Imagen no válida', 'invalid_setting');
            }
            $ogImage = $value === '' ? null : $value;
        }
        $organization = $this->organization;
        if (array_key_exists('organization', $changes)) {
            $parsed = self::organization($changes['organization'], $organization);
            if ($parsed->isErr()) {
                return $parsed;
            }
            $organization = $parsed->value();
        }
        $texts = ['robotsTxt' => [$this->robotsTxt, 5000], 'llmsTxt' => [$this->llmsTxt, 20000]];
        foreach ($texts as $key => [$current, $max]) {
            if (array_key_exists($key, $changes)) {
                if (! is_string($changes[$key]) || mb_strlen($changes[$key]) > $max) {
                    return CmsError::invalid($key, "Texto de hasta {$max} caracteres", 'invalid_setting');
                }
                $texts[$key][0] = $changes[$key];
            }
        }
        $verification = $this->verification;
        if (array_key_exists('verification', $changes)) {
            $value = $changes['verification'];
            if (! is_array($value) || ($value !== [] && array_is_list($value)) || count($value) > 10) {
                return CmsError::invalid('verification', 'Las verificaciones son un objeto buscador → código', 'invalid_setting');
            }
            $verification = [];
            foreach ($value as $engine => $code) {
                if (preg_match('/^[a-z]{2,20}$/', (string) $engine) !== 1 || ! is_string($code) || mb_strlen($code) > 120 || preg_match('/[<>"]/', $code) === 1) {
                    return CmsError::invalid('verification', 'Código de verificación no válido', 'invalid_setting');
                }
                $verification[(string) $engine] = Text::trim($code);
            }
        }

        return Result::ok(new self($siteName, $separator, $ogImage, $organization, $texts['robotsTxt'][0], $texts['llmsTxt'][0], $verification));
    }

    /**
     * @param  array{name: string, legalName: string, url: string, logoMediaId: ?string, sameAs: list<string>, email: string, phone: string}  $current
     * @return Result<array{name: string, legalName: string, url: string, logoMediaId: ?string, sameAs: list<string>, email: string, phone: string}>
     */
    private static function organization(mixed $value, array $current): Result
    {
        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            return CmsError::invalid('organization', 'Los datos de la organización son un objeto', 'invalid_setting');
        }
        $organization = $current;
        foreach ($value as $key => $field) {
            if (! in_array($key, self::ORGANIZATION_KEYS, true)) {
                return CmsError::invalid('organization', "Campo desconocido en la organización: {$key}", 'invalid_setting');
            }
            if ($key === 'sameAs') {
                if (! is_array($field) || ! array_is_list($field) || count($field) > 10) {
                    return CmsError::invalid('organization.sameAs', 'Hasta 10 URL de perfiles', 'invalid_setting');
                }
                $urls = [];
                foreach ($field as $url) {
                    if (! is_string($url) || preg_match('#^https://[^\s]+$#i', $url) !== 1 || mb_strlen($url) > 300) {
                        return CmsError::invalid('organization.sameAs', 'Cada perfil debe ser una URL https', 'invalid_setting');
                    }
                    $urls[] = $url;
                }
                $organization['sameAs'] = $urls;

                continue;
            }
            if ($key === 'logoMediaId') {
                if ($field !== null && (! is_string($field) || strlen($field) > 36)) {
                    return CmsError::invalid('organization.logoMediaId', 'Logotipo no válido', 'invalid_setting');
                }
                $organization['logoMediaId'] = $field === '' ? null : $field;

                continue;
            }
            if (! is_string($field) || mb_strlen($field) > 190) {
                return CmsError::invalid("organization.{$key}", 'Texto de hasta 190 caracteres', 'invalid_setting');
            }
            if ($key === 'url' && $field !== '' && preg_match('#^https?://[^\s]+$#i', $field) !== 1) {
                return CmsError::invalid('organization.url', 'La URL de la organización debe ser absoluta', 'invalid_setting');
            }
            $organization[$key] = Text::trim($field);
        }

        return Result::ok($organization);
    }
}
