<?php

declare(strict_types=1);

namespace App\Domain\Seo;

use App\Domain\Shared\Locale;
use DateTimeImmutable;

/**
 * Plantillas SEO de un tipo de entidad en un idioma (tabla `seo_templates`, §3.5.2). `fallback()` son las de fábrica: las usa el
 * sembrado y también la API si falta la fila (una plantilla borrada nunca deja una página sin título).
 */
final readonly class SeoTemplateSet
{
    public function __construct(
        public SeoEntityType $entityType,
        public Locale $locale,
        public string $titleTemplate,
        public string $descriptionTemplate,
        public ?string $ogTitleTemplate,
        public ?string $ogDescriptionTemplate,
        public bool $robotsIndex,
        public bool $robotsFollow,
        public ?string $schemaType,
        public ?string $updatedBy = null,
        public ?DateTimeImmutable $updatedAt = null,
    ) {}

    public static function fallback(SeoEntityType $type, Locale $locale): self
    {
        [$title, $description, $schema] = match ($type) {
            SeoEntityType::Page => [
                '%%title%% %%sep%% %%sitename%%',
                '%%excerpt%%',
                'WebPage',
            ],
            SeoEntityType::Ally => $locale === Locale::Es
                ? ['%%ally_name%%, %%ally_type%% privado en %%zone%% %%sep%% %%sitename%%', '%%ally_type%% privado en %%zone%%: %%excerpt%%. Reserva y paga en línea con %%sitename%%.', 'Service']
                : ['%%ally_name%%, private %%ally_type%% in %%zone%% %%sep%% %%sitename%%', 'Private %%ally_type%% in %%zone%%: %%excerpt%%. Book and pay online with %%sitename%%.', 'Service'],
            SeoEntityType::Zone => $locale === Locale::Es
                ? ['Chefs privados en %%zone%% %%sep%% %%sitename%%', 'Reserva chefs privados, mixólogos y sommeliers verificados en %%zone%%. Paga en línea y con garantía en %%sitename%%.', 'CollectionPage']
                : ['Private chefs in %%zone%% %%sep%% %%sitename%%', 'Book verified private chefs, mixologists and sommeliers in %%zone%%. Pay online, protected by %%sitename%%.', 'CollectionPage'],
            SeoEntityType::Occasion => $locale === Locale::Es
                ? ['%%occasion%% con chef privado %%sep%% %%sitename%%', '%%occasion%% en Bahía de Banderas y Puerto Vallarta: chefs privados, mixólogos y sommeliers verificados. Reserva con %%sitename%%.', 'CollectionPage']
                : ['%%occasion%% with a private chef %%sep%% %%sitename%%', '%%occasion%% in Banderas Bay and Puerto Vallarta: verified private chefs, mixologists and sommeliers. Book with %%sitename%%.', 'CollectionPage'],
            SeoEntityType::Listing => $locale === Locale::Es
                ? ['Chefs, mixólogos y sommeliers privados %%sep%% %%sitename%%', 'Encuentra chefs privados, mixólogos y sommeliers verificados en Bahía de Banderas y Puerto Vallarta y reserva en línea.', 'CollectionPage']
                : ['Private chefs, mixologists and sommeliers %%sep%% %%sitename%%', 'Find verified private chefs, mixologists and sommeliers in Banderas Bay and Puerto Vallarta and book online.', 'CollectionPage'],
        };

        return new self($type, $locale, $title, $description, null, null, true, true, $schema);
    }

    /**
     * Las plantillas de fábrica de todos los tipos e idiomas.
     *
     * @return list<self>
     */
    public static function defaults(): array
    {
        $all = [];
        foreach (SeoEntityType::cases() as $type) {
            foreach (Locale::cases() as $locale) {
                $all[] = self::fallback($type, $locale);
            }
        }

        return $all;
    }
}
