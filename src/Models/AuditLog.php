<?php

declare(strict_types=1);

namespace Ghca\Platforms\Models;

use PDO;

final class AuditLog
{
    public function __construct(private PDO $db)
    {
    }

    public function record(
        ?int $adminId,
        ?string $usernameSnapshot,
        string $action,
        ?string $entityType = null,
        ?string $entityId = null,
        ?string $details = null
    ): void {
        $stmt = $this->db->prepare(
            'INSERT INTO audit_log (admin_id, username_snapshot, action, entity_type, entity_id, details, ip_address, user_agent)
             VALUES (:admin_id, :username, :action, :entity_type, :entity_id, :details, :ip, :ua)'
        );
        $stmt->execute([
            'admin_id' => $adminId,
            'username' => $usernameSnapshot,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'details' => $details,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
            'ua' => isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr($_SERVER['HTTP_USER_AGENT'], 0, 255) : null,
        ]);
    }

    public function recent(int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $stmt = $this->db->query('SELECT * FROM audit_log ORDER BY created_at DESC, id DESC LIMIT ' . $limit);
        return $stmt->fetchAll();
    }
}
