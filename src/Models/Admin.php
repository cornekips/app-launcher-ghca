<?php

declare(strict_types=1);

namespace Ghca\Platforms\Models;

use PDO;

final class Admin
{
    public function __construct(private PDO $db)
    {
    }

    public function findByUsername(string $username): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM admins WHERE username = :username LIMIT 1');
        $stmt->execute(['username' => $username]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function findById(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM admins WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function create(string $username, string $email, string $passwordHash): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO admins (username, email, password_hash) VALUES (:username, :email, :password_hash)'
        );
        $stmt->execute([
            'username' => $username,
            'email' => $email,
            'password_hash' => $passwordHash,
        ]);
        return (int) $this->db->lastInsertId();
    }

    public function setTotpSecret(int $id, string $secret): void
    {
        $stmt = $this->db->prepare('UPDATE admins SET totp_secret = :secret WHERE id = :id');
        $stmt->execute(['secret' => $secret, 'id' => $id]);
    }

    public function confirmTotp(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE admins SET totp_confirmed_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function clearTotp(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE admins SET totp_secret = NULL, totp_confirmed_at = NULL WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    public function updatePassword(int $id, string $passwordHash): void
    {
        $stmt = $this->db->prepare('UPDATE admins SET password_hash = :hash WHERE id = :id');
        $stmt->execute(['hash' => $passwordHash, 'id' => $id]);
    }

    public function recordSuccessfulLogin(int $id): void
    {
        $stmt = $this->db->prepare('UPDATE admins SET last_login_at = NOW() WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }
}
