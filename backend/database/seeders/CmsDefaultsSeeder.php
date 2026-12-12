<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Application\Ports\Clock;
use App\Domain\Seo\SeoSettings;
use App\Domain\Seo\SeoTemplateSet;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Valores iniciales del CMS (seguros para producción): plantillas SEO por tipo e idioma, ajustes del sitio (nombre
 * "ChefConnectMX", separador "·") y los globales publicados (menú, pie con enlaces y legales, aviso y contacto).
 *
 * Es idempotente y **nunca sobrescribe** lo que el equipo ya editó: solo inserta lo que falte. Los enlaces de los globales van sin
 * prefijo de idioma (`/how-it-works`); el front agrega el del idioma visitado.
 */
final class CmsDefaultsSeeder extends Seeder
{
    public function run(Clock $clock): void
    {
        $now = $clock->now()->format('Y-m-d H:i:s.v');

        foreach (SeoTemplateSet::defaults() as $template) {
            DB::table('seo_templates')->insertOrIgnore([
                'entity_type' => $template->entityType->value,
                'locale' => $template->locale->value,
                'title_tpl' => $template->titleTemplate,
                'description_tpl' => $template->descriptionTemplate,
                'og_title_tpl' => $template->ogTitleTemplate,
                'og_description_tpl' => $template->ogDescriptionTemplate,
                'robots_default' => self::json(['index' => $template->robotsIndex, 'follow' => $template->robotsFollow]),
                'schema_type' => $template->schemaType,
                'updated_by' => null,
                'updated_at' => $now,
            ]);
        }

        $settings = SeoSettings::defaults()->toMap();
        $settings['organization']['email'] = (string) config('chefconnect.support_email', '');
        $settings['organization']['url'] = (string) config('chefconnect.frontend_url', '');
        foreach ($settings as $key => $value) {
            DB::table('seo_settings')->insertOrIgnore([
                'setting_key' => $key,
                'value' => self::json($value),
                'updated_by' => null,
                'updated_at' => $now,
            ]);
        }

        foreach (self::globals() as $locale => $globals) {
            foreach ($globals as $key => $content) {
                DB::table('site_globals')->insertOrIgnore([
                    'global_key' => $key,
                    'locale' => $locale,
                    'draft' => self::json($content),
                    'published' => self::json($content),
                    'published_at' => $now,
                    'updated_by' => null,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /** @return array<string, array<string, array<string, mixed>>> idioma → clave → contenido */
    private static function globals(): array
    {
        $contact = [
            'email' => (string) config('chefconnect.support_email', ''),
            'whatsapp' => (string) (config('chefconnect.whatsapp_number') ?? ''),
            'phone' => '',
            'hours' => '',
        ];

        return [
            'es' => [
                'header' => [
                    'logo' => ['mediaId' => null, 'alt' => 'ChefConnectMX'],
                    'menu' => [
                        ['label' => 'Chefs', 'href' => '/allies?type=chef', 'children' => []],
                        ['label' => 'Mixólogos', 'href' => '/allies?type=mixologist', 'children' => []],
                        ['label' => 'Sommeliers', 'href' => '/allies?type=sommelier', 'children' => []],
                        ['label' => 'Cómo funciona', 'href' => '/how-it-works', 'children' => []],
                        ['label' => 'Quiero ser aliado', 'href' => '/become-an-ally', 'children' => []],
                    ],
                    'cta' => ['label' => 'Reservar una experiencia', 'href' => '/allies'],
                ],
                'footer' => [
                    'columns' => [
                        ['title' => 'Explora', 'links' => [
                            ['label' => 'Chefs privados', 'href' => '/allies?type=chef'],
                            ['label' => 'Mixólogos', 'href' => '/allies?type=mixologist'],
                            ['label' => 'Sommeliers', 'href' => '/allies?type=sommelier'],
                            ['label' => 'Todos los aliados', 'href' => '/allies'],
                        ]],
                        ['title' => 'ChefConnectMX', 'links' => [
                            ['label' => 'Cómo funciona', 'href' => '/how-it-works'],
                            ['label' => 'Garantía ChefConnect', 'href' => '/guarantee'],
                            ['label' => 'Qué verificamos', 'href' => '/verification'],
                            ['label' => 'Preguntas frecuentes', 'href' => '/faq'],
                            ['label' => 'Quiero ser aliado', 'href' => '/become-an-ally'],
                        ]],
                    ],
                    'legal' => [
                        ['label' => 'Términos y condiciones', 'href' => '/legal/terms'],
                        ['label' => 'Aviso de privacidad', 'href' => '/legal/privacy'],
                    ],
                    'social' => [],
                    'note' => 'Experiencias gastronómicas privadas en Bahía de Banderas y Puerto Vallarta.',
                ],
                'announcement' => [
                    'enabled' => true,
                    'text' => 'Experiencias culinarias únicas',
                    'linkLabel' => 'Explorar',
                    'href' => '/allies',
                    'startsAt' => null,
                    'endsAt' => null,
                ],
                'contact' => $contact + ['address' => 'Bahía de Banderas y Puerto Vallarta, México'],
            ],
            'en' => [
                'header' => [
                    'logo' => ['mediaId' => null, 'alt' => 'ChefConnectMX'],
                    'menu' => [
                        ['label' => 'Chefs', 'href' => '/allies?type=chef', 'children' => []],
                        ['label' => 'Mixologists', 'href' => '/allies?type=mixologist', 'children' => []],
                        ['label' => 'Sommeliers', 'href' => '/allies?type=sommelier', 'children' => []],
                        ['label' => 'How it works', 'href' => '/how-it-works', 'children' => []],
                        ['label' => 'Become an ally', 'href' => '/become-an-ally', 'children' => []],
                    ],
                    'cta' => ['label' => 'Book an experience', 'href' => '/allies'],
                ],
                'footer' => [
                    'columns' => [
                        ['title' => 'Explore', 'links' => [
                            ['label' => 'Private chefs', 'href' => '/allies?type=chef'],
                            ['label' => 'Mixologists', 'href' => '/allies?type=mixologist'],
                            ['label' => 'Sommeliers', 'href' => '/allies?type=sommelier'],
                            ['label' => 'All allies', 'href' => '/allies'],
                        ]],
                        ['title' => 'ChefConnectMX', 'links' => [
                            ['label' => 'How it works', 'href' => '/how-it-works'],
                            ['label' => 'ChefConnect guarantee', 'href' => '/guarantee'],
                            ['label' => 'What we verify', 'href' => '/verification'],
                            ['label' => 'FAQ', 'href' => '/faq'],
                            ['label' => 'Become an ally', 'href' => '/become-an-ally'],
                        ]],
                    ],
                    'legal' => [
                        ['label' => 'Terms and conditions', 'href' => '/legal/terms'],
                        ['label' => 'Privacy notice', 'href' => '/legal/privacy'],
                    ],
                    'social' => [],
                    'note' => 'Private dining experiences in Banderas Bay and Puerto Vallarta.',
                ],
                'announcement' => [
                    'enabled' => true,
                    'text' => 'Unique culinary experiences',
                    'linkLabel' => 'Explore',
                    'href' => '/allies',
                    'startsAt' => null,
                    'endsAt' => null,
                ],
                'contact' => $contact + ['address' => 'Banderas Bay and Puerto Vallarta, Mexico'],
            ],
        ];
    }

    private static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
