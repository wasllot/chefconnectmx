<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\Actor;
use App\Application\ReadModels\Panels\AdminTable;
use App\Application\ReadModels\Panels\PageRequest;
use App\Application\ReadModels\Panels\TableFilters;

final readonly class ListAdminTableInput
{
    public function __construct(
        public Actor $actor,
        public AdminTable $table,
        public TableFilters $filters = new TableFilters,
        public PageRequest $page = new PageRequest,
    ) {}
}
