<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Cms;

use App\Application\Ports\Cms\CmsTemplateRepository;
use App\Domain\Cms\CmsTemplate;
use Illuminate\Database\ConnectionInterface;

/** Plantillas de página (`page_templates`). */
final class MySqlCmsTemplateRepository implements CmsTemplateRepository
{
    public function __construct(private readonly ConnectionInterface $db) {}

    public function find(string $id): ?CmsTemplate
    {
        $row = $this->db->table('page_templates')->where('id', $id)->first();

        return $row === null ? null : CmsRows::template($row);
    }

    public function insert(CmsTemplate $template): void
    {
        $this->db->table('page_templates')->insert(CmsRows::templateColumns($template));
    }

    public function update(CmsTemplate $template): void
    {
        $columns = CmsRows::templateColumns($template);
        unset($columns['id'], $columns['created_at'], $columns['created_by'], $columns['is_builtin']);
        $this->db->table('page_templates')->where('id', $template->id)->update($columns);
    }

    public function delete(string $id): void
    {
        $this->db->table('page_templates')->where('id', $id)->delete();
    }
}
