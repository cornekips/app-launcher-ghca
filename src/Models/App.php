<?php

declare(strict_types=1);

namespace Ghca\Platforms\Models;

use PDO;

final class App
{
    public function __construct(private PDO $db)
    {
    }

    public function allActive(): array
    {
        $stmt = $this->db->query(
            'SELECT id, name, url, icon_path, tag, open_in_new_tab FROM apps
             WHERE is_active = 1 ORDER BY sort_order ASC, name ASC'
        );
        return $stmt->fetchAll();
    }

    public function allForAdmin(): array
    {
        $stmt = $this->db->query('SELECT * FROM apps ORDER BY sort_order ASC, name ASC');
        return $stmt->fetchAll();
    }

    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM apps WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * @param array{name:string,url:string,icon_path:?string,tag:?string,sort_order:int,is_active:bool,open_in_new_tab:bool} $data
     */
    public function create(array $data, int $adminId): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO apps (name, url, icon_path, tag, sort_order, is_active, open_in_new_tab, created_by, updated_by)
             VALUES (:name, :url, :icon_path, :tag, :sort_order, :is_active, :open_in_new_tab, :created_by, :updated_by)'
        );
        $stmt->execute([
            'name' => $data['name'],
            'url' => $data['url'],
            'icon_path' => $data['icon_path'],
            'tag' => $data['tag'],
            'sort_order' => $data['sort_order'],
            'is_active' => $data['is_active'] ? 1 : 0,
            'open_in_new_tab' => $data['open_in_new_tab'] ? 1 : 0,
            'created_by' => $adminId,
            'updated_by' => $adminId,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function update(int $id, array $data, int $adminId): void
    {
        $fields = [
            'name = :name',
            'url = :url',
            'tag = :tag',
            'sort_order = :sort_order',
            'is_active = :is_active',
            'open_in_new_tab = :open_in_new_tab',
            'updated_by = :admin_id',
        ];
        $params = [
            'id' => $id,
            'name' => $data['name'],
            'url' => $data['url'],
            'tag' => $data['tag'],
            'sort_order' => $data['sort_order'],
            'is_active' => $data['is_active'] ? 1 : 0,
            'open_in_new_tab' => $data['open_in_new_tab'] ? 1 : 0,
            'admin_id' => $adminId,
        ];

        if (array_key_exists('icon_path', $data)) {
            $fields[] = 'icon_path = :icon_path';
            $params['icon_path'] = $data['icon_path'];
        }

        $sql = 'UPDATE apps SET ' . implode(', ', $fields) . ' WHERE id = :id';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
    }

    public function delete(int $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM apps WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function updateSortOrder(int $id, int $sortOrder): void
    {
        $stmt = $this->db->prepare('UPDATE apps SET sort_order = :sort_order WHERE id = :id');
        $stmt->execute(['sort_order' => $sortOrder, 'id' => $id]);
    }
}
