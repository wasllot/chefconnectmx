<?php

declare(strict_types=1);

namespace App\Application\Ports\Cms;

use App\Domain\Cms\CmsTemplate;

/** Plantillas de página. */
interface CmsTemplateRepository
{
    public function find(string $id): ?CmsTemplate;

    public function insert(CmsTemplate $template): void;

    public function update(CmsTemplate $template): void;

    public function delete(string $id): void;
}
