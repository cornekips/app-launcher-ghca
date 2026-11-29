<?php

declare(strict_types=1);

namespace Ghca\Platforms\Auth;

use PDO;

/**
 * Per username+IP login throttling, backed by the login_attempts table.
 * Applied identically to unknown usernames so lockout behavior cannot be
 * used to enumerate valid admin accounts.
 */
final class RateLimiter
{
    public function __construct(
        private PDO $db,
        private int $maxAttempts,
        private int $lockoutMinutes
    ) {
    }

    public function recordAttempt(string $username, string $ip, bool $success): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO login_attempts (username, ip_address, success) VALUES (:username, :ip, :success)'
        );
        $stmt->execute([
            'username' => mb_substr($username, 0, 64),
            'ip' => $ip,
            'success' => $success ? 1 : 0,
        ]);
    }

    public function isLocked(string $username, string $ip): bool
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM login_attempts
             WHERE username = :username AND ip_address = :ip AND success = 0
               AND created_at > (NOW() - INTERVAL :minutes MINUTE)'
        );
        $stmt->bindValue('username', mb_substr($username, 0, 64));
        $stmt->bindValue('ip', $ip);
        $stmt->bindValue('minutes', $this->lockoutMinutes, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn() >= $this->maxAttempts;
    }

    public function clear(string $username, string $ip): void
    {
        $stmt = $this->db->prepare(
            'DELETE FROM login_attempts WHERE username = :username AND ip_address = :ip'
        );
        $stmt->execute(['username' => mb_substr($username, 0, 64), 'ip' => $ip]);
    }
}
