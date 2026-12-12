<?php

declare(strict_types=1);

namespace App\Application\UseCases\Panels\Admin;

use App\Application\ReadModels\Panels\AdminPanelReader;
use App\Application\ReadModels\Panels\AdminTable;
use App\Application\ReadModels\Panels\Page;
use App\Domain\Shared\Result;

/**
 * `GET /panel/admin/{tabla}` (y su exportación CSV): una página de una tabla del administrador con búsqueda, filtros y orden.
 * Solo el administrador.
 */
final readonly class ListAdminTable
{
    public function __construct(private AdminPanelReader $panel) {}

    /** @return Result<Page<object>> */
    public function execute(ListAdminTableInput $input): Result
    {
        $allowed = $input->actor->requireAdmin();
        if ($allowed->isErr()) {
            return $allowed;
        }

        $filters = $input->filters;
        $page = $input->page;

        return Result::ok(match ($input->table) {
            AdminTable::Bookings => $this->panel->bookings($filters, $page),
            AdminTable::Allies => $this->panel->allies($filters, $page),
            AdminTable::Users => $this->panel->users($filters, $page),
            AdminTable::Refunds => $this->panel->refunds($filters, $page),
            AdminTable::Payouts => $this->panel->payouts($filters, $page),
            AdminTable::Claims => $this->panel->claims($filters, $page),
            AdminTable::Reviews => $this->panel->reviews($filters, $page),
            AdminTable::Audit => $this->panel->audit($filters, $page),
        });
    }
}
