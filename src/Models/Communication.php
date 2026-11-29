<?php

declare(strict_types=1);

namespace Ghca\Platforms\Models;

use PDO;

/**
 * Singleton "communications" record (id = 1) that drives the right-hand
 * banner + announcement panel on the public launcher.
 */
final class Communication
{
    public function __construct(private PDO $db)
    {
    }

    public function get(): array
    {
        $stmt = $this->db->query('SELECT * FROM communications WHERE id = 1 LIMIT 1');
        $row = $stmt->fetch();
        return $row ?: [
            'id' => 1,
            'banner_image_path' => null,
            'banner_alt_text' => null,
            'banner_link_url' => null,
            'html_content' => '',
            'updated_at' => null,
        ];
    }

    /**
     * @param array{banner_alt_text:?string,banner_link_url:?string,html_content:string,banner_image_path?:?string} $data
     */
    public function update(array $data, int $adminId): void
    {
        $fields = [
            'banner_alt_text = :banner_alt_text',
            'banner_link_url = :banner_link_url',
            'html_content = :html_content',
            'updated_by = :admin_id',
        ];
        $params = [
            'banner_alt_text' => $data['banner_alt_text'],
            'banner_link_url' => $data['banner_link_url'],
            'html_content' => $data['html_content'],
            'admin_id' => $adminId,
        ];

        if (array_key_exists('banner_image_path', $data)) {
            $fields[] = 'banner_image_path = :banner_image_path';
            $params['banner_image_path'] = $data['banner_image_path'];
        }

        $sql = 'UPDATE communications SET ' . implode(', ', $fields) . ' WHERE id = 1';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
    }
}
