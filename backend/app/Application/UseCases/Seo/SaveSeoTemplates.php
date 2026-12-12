<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\AuditEntry;
use App\Application\Ports\AuditLog;
use App\Application\Ports\Clock;
use App\Application\Ports\Cms\CmsTransaction;
use App\Application\Ports\Cms\SeoTemplateRepository;
use App\Application\UseCases\Cms\CacheTags;
use App\Application\UseCases\Cms\CmsAccess;
use App\Application\UseCases\Cms\Revalidator;
use App\Domain\Cms\CmsError;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Seo\SeoMetaRules;
use App\Domain\Seo\SeoTemplateSet;
use App\Domain\Shared\Err;
use App\Domain\Shared\Locale;
use App\Domain\Shared\Result;
use App\Domain\Shared\Text;

/** Cambia plantillas SEO por tipo e idioma (solo administrador). Cambian títulos de todo el sitio: se invalida todo el SEO. */
final class SaveSeoTemplates
{
    public function __construct(
        private readonly SeoTemplateRepository $templates,
        private readonly CmsTransaction $transaction,
        private readonly Revalidator $revalidator,
        private readonly Clock $clock,
        private readonly AuditLog $audit,
    ) {}

    /** @return Result<list<SeoTemplateSet>> las guardadas */
    public function execute(SaveSeoTemplatesInput $input): Result
    {
        $allowed = CmsAccess::requireAdmin($input->actor);
        if ($allowed->isErr()) {
            return $allowed;
        }
        if ($input->templates === []) {
            return CmsError::invalid('templates', 'Manda al menos una plantilla', 'empty');
        }
        $sets = [];
        foreach ($input->templates as $index => $data) {
            $set = $this->build($data, $index, $input->actor->userId);
            if ($set instanceof Err) {
                return $set;
            }
            $sets[] = $set;
        }

        $this->transaction->run(function () use ($sets, $input): void {
            foreach ($sets as $set) {
                $this->templates->save($set);
            }
            $this->audit->record(new AuditEntry($input->actor->userId, 'seo.templates.updated', 'seo_templates', 'all', [
                'templates' => array_map(static fn (SeoTemplateSet $s): string => "{$s->entityType->value}:{$s->locale->value}", $sets),
            ]));
        });
        $this->revalidator->tags([CacheTags::SEO, CacheTags::CMS]);

        return Result::ok($sets);
    }

    /** @param  array<string, mixed>  $data */
    private function build(array $data, int $index, string $actorId): SeoTemplateSet|Err
    {
        $field = static fn (string $name): string => "templates.{$index}.{$name}";
        $type = SeoEntityType::tryFrom(is_string($data['entityType'] ?? null) ? $data['entityType'] : '');
        $locale = Locale::tryFrom(is_string($data['locale'] ?? null) ? $data['locale'] : '');
        if ($type === null || $locale === null) {
            return CmsError::invalid($field('entityType'), 'Tipo o idioma no válido', 'invalid_template');
        }
        $texts = [];
        foreach (['titleTpl' => 255, 'descriptionTpl' => 500, 'ogTitleTpl' => 255, 'ogDescriptionTpl' => 500] as $key => $max) {
            $value = is_string($data[$key] ?? null) ? Text::trim($data[$key]) : '';
            if (mb_strlen($value) > $max) {
                return CmsError::invalid($field($key), "Hasta {$max} caracteres", 'too_long');
            }
            $texts[$key] = $value;
        }
        if ($texts['titleTpl'] === '') {
            return CmsError::invalid($field('titleTpl'), 'La plantilla del título es obligatoria', 'invalid_template');
        }
        $schema = SeoMetaRules::schemaType(is_string($data['schemaType'] ?? null) ? $data['schemaType'] : null);
        if ($schema->isErr()) {
            return $schema;
        }
        $robots = is_array($data['robotsDefault'] ?? null) ? $data['robotsDefault'] : [];

        return new SeoTemplateSet(
            entityType: $type,
            locale: $locale,
            titleTemplate: $texts['titleTpl'],
            descriptionTemplate: $texts['descriptionTpl'],
            ogTitleTemplate: $texts['ogTitleTpl'] === '' ? null : $texts['ogTitleTpl'],
            ogDescriptionTemplate: $texts['ogDescriptionTpl'] === '' ? null : $texts['ogDescriptionTpl'],
            robotsIndex: ($robots['index'] ?? true) !== false,
            robotsFollow: ($robots['follow'] ?? true) !== false,
            schemaType: $schema->value(),
            updatedBy: $actorId,
            updatedAt: $this->clock->now(),
        );
    }
}
