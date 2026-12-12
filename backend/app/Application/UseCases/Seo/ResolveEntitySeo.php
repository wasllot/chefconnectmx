<?php

declare(strict_types=1);

namespace App\Application\UseCases\Seo;

use App\Application\Ports\Cms\SeoEntityDirectory;
use App\Domain\Cms\CmsError;
use App\Domain\Seo\SeoEntityType;
use App\Domain\Shared\Result;

/** SEO resuelto de un aliado, zona, ocasión o del listado, con las plantillas y los datos del catálogo. */
final class ResolveEntitySeo
{
    public function __construct(
        private readonly SeoEntityDirectory $directory,
        private readonly SeoResolver $resolver,
    ) {}

    /** @return Result<ResolvedSeo> */
    public function execute(ResolveEntitySeoInput $input): Result
    {
        if ($input->entityType === SeoEntityType::Page) {
            return CmsError::invalid('entityType', 'Las páginas del builder traen su SEO en GET /cms/pages/resolve', 'invalid_entity_type');
        }
        $entity = $this->directory->find($input->entityType, $input->slug, $input->locale, $input->allyType);
        if ($entity === null) {
            return CmsError::notFound('No existe o no está publicado');
        }

        return Result::ok($this->resolver->forEntity($entity, $input->locale));
    }
}
